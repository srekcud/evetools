<?php

declare(strict_types=1);

namespace App\Service\Industry\Blueprint;

use App\Constant\EveConstants;
use App\Entity\Character;
use App\Entity\OwnedBlueprint;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\User;
use App\Enum\IndustryActivityType;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CorpAssetVisibilityRepository;
use App\Repository\OwnedBlueprintRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivityRepository;
use App\Service\ESI\CorporationDirectorAccess;
use App\Service\TypeNameResolver;

class BlueprintLibraryReader
{
    public const string STATE_KNOWN = 'known';
    public const string STATE_NO_DIRECTOR = 'no_director';
    public const string STATE_NO_VISIBILITY = 'no_visibility';

    public const string KIND_ORIGINAL = 'bpo';
    public const string KIND_COPY = 'bpc';
    public const string KIND_REACTION = 'bpr';

    private const array PRODUCT_ACTIVITY_IDS = [IndustryActivityType::Manufacturing->value, IndustryActivityType::Reaction->value];

    private const array KIND_RANK = [self::KIND_ORIGINAL => 0, self::KIND_REACTION => 1, self::KIND_COPY => 2];

    public const string SCOPE_PERSONAL = 'personal';
    public const string SCOPE_CORPORATION = 'corporation';

    public const string UNKNOWN_TYPE_NAME = 'unknown_type';

    public function __construct(
        private readonly OwnedBlueprintRepository $ownedBlueprintRepository,
        private readonly CorpAssetVisibilityRepository $visibilityRepository,
        private readonly CorporationDirectorAccess $directorAccess,
        private readonly TypeNameResolver $typeNameResolver,
        private readonly CachedIndustryJobRepository $jobRepository,
        private readonly CachedAssetRepository $assetRepository,
        private readonly IndustryActivityRepository $activityRepository,
        private readonly IndustryActivityProductRepository $productRepository,
    ) {
    }

    public function readFor(User $user, BlueprintLibraryQuery $query = new BlueprintLibraryQuery()): BlueprintLibrary
    {
        $main = $user->getMainCharacter() ?? throw new \LogicException('Cannot read the blueprint library of a user without main character');
        $corporationId = $main->getCorporationId();

        $personal = $this->ownedBlueprintRepository->findLibraryLinesByCharacters($user->getCharacters()->getValues());
        [$corporationState, $corporate] = $this->corporationLines($corporationId, $user);

        $names = $this->typeNameResolver->findNamesWithoutHydration(array_values(array_unique([
            ...array_column($personal, 'typeId'),
            ...array_column($corporate, 'typeId'),
        ])));
        $divisionNames = $corporate === [] ? [] : $this->assetRepository->findDistinctDivisions($corporationId);
        $reactionFormulaTypeIds = array_flip($this->activityRepository->findTypeIdsByActivityId(IndustryActivityType::Reaction->value));

        $rows = [
            ...$this->rowsOf($personal, self::SCOPE_PERSONAL, $names, $divisionNames, $main, $reactionFormulaTypeIds),
            ...$this->rowsOf($corporate, self::SCOPE_CORPORATION, $names, $divisionNames, $main, $reactionFormulaTypeIds),
        ];

        if ($query->usedByRunningJobOnly) {
            $rows = $this->flaggedByRunningJob($rows);
        }
        if ($query->productTypeIds !== []) {
            $rows = $this->rowsProducing($rows, $query->productTypeIds);
        }
        $search = self::normalized($query->search);
        $rows = array_values(array_filter($rows, static fn (BlueprintLibraryRow $row): bool => self::matchesScopeSearchAndJob($row, $query, $search)));

        $countByKind = [
            'bpo' => self::blueprintsOfKind($rows, self::KIND_ORIGINAL),
            'bpc' => self::blueprintsOfKind($rows, self::KIND_COPY),
            'bpr' => self::blueprintsOfKind($rows, self::KIND_REACTION),
        ];

        if ($query->kinds !== []) {
            $rows = array_values(array_filter($rows, static fn (BlueprintLibraryRow $row): bool => in_array($row->kind, $query->kinds, true)));
        }
        $rows = self::sorted($rows);

        $total = count($rows);
        $pageCount = max(1, (int) ceil($total / BlueprintLibraryQuery::PAGE_SIZE));
        $page = min(max(1, $query->page), $pageCount);
        $pageRows = array_slice($rows, ($page - 1) * BlueprintLibraryQuery::PAGE_SIZE, BlueprintLibraryQuery::PAGE_SIZE);
        if (!$query->usedByRunningJobOnly) {
            $pageRows = $this->flaggedByRunningJob($pageRows);
        }

        return new BlueprintLibrary($corporationState, $this->withProducts($pageRows), $total, $page, $pageCount, $countByKind);
    }

    /**
     * @param list<BlueprintLibraryRow> $rows
     * @param list<int> $productTypeIds
     * @return list<BlueprintLibraryRow>
     */
    private function rowsProducing(array $rows, array $productTypeIds): array
    {
        $producers = array_flip($this->productRepository->findBlueprintTypeIdsProducing($productTypeIds, self::PRODUCT_ACTIVITY_IDS));
        $candidates = array_values(array_filter($rows, static fn (BlueprintLibraryRow $row): bool => isset($producers[$row->typeId])));
        $products = $this->productRepository->findProductsForBlueprints(array_keys($producers), self::PRODUCT_ACTIVITY_IDS);

        return array_values(array_filter(
            $candidates,
            static fn (BlueprintLibraryRow $row): bool => in_array(($products[self::productKeyOf($row)] ?? null)?->getProductTypeId(), $productTypeIds, true),
        ));
    }

    /**
     * @param list<BlueprintLibraryRow> $rows
     * @return list<BlueprintLibraryRow>
     */
    private function withProducts(array $rows): array
    {
        $products = $this->productRepository->findProductsForBlueprints(
            array_values(array_unique(array_map(static fn (BlueprintLibraryRow $row): int => $row->typeId, $rows))),
            self::PRODUCT_ACTIVITY_IDS,
        );
        $productNames = $this->typeNameResolver->findNames(array_values(array_unique(array_map(
            static fn (IndustryActivityProduct $product): int => $product->getProductTypeId(),
            array_values($products),
        ))));

        return array_map(static function (BlueprintLibraryRow $row) use ($products, $productNames): BlueprintLibraryRow {
            $productTypeId = ($products[self::productKeyOf($row)] ?? null)?->getProductTypeId();

            return $row->withProduct($productTypeId, $productTypeId === null ? null : $productNames[$productTypeId] ?? self::UNKNOWN_TYPE_NAME);
        }, $rows);
    }

    private static function matchesScopeSearchAndJob(BlueprintLibraryRow $row, BlueprintLibraryQuery $query, string $search): bool
    {
        if ($query->scope !== null && $row->scope !== $query->scope) {
            return false;
        }
        if ($query->usedByRunningJobOnly && !$row->usedByRunningJob) {
            return false;
        }

        return $search === '' || str_contains(self::normalized($row->name), $search);
    }

    private static function normalized(string $text): string
    {
        $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);

        return mb_strtolower((string) preg_replace('/\p{Mn}+/u', '', $decomposed === false ? $text : $decomposed));
    }

    /** @param list<BlueprintLibraryRow> $rows */
    private static function blueprintsOfKind(array $rows, string $kind): int
    {
        return array_sum(array_map(
            static fn (BlueprintLibraryRow $row): int => $row->kind === $kind ? $row->count : 0,
            $rows,
        ));
    }

    private static function productKeyOf(BlueprintLibraryRow $row): string
    {
        $activity = $row->kind === self::KIND_REACTION ? IndustryActivityType::Reaction : IndustryActivityType::Manufacturing;

        return $row->typeId . '-' . $activity->value;
    }

    /** @return array{string, list<array<string, mixed>>} */
    private function corporationLines(int $corporationId, User $user): array
    {
        if (!$this->directorAccess->isConnected($corporationId, [EveConstants::CORPORATION_BLUEPRINTS_SCOPE])) {
            return [self::STATE_NO_DIRECTOR, []];
        }

        $visibility = $this->visibilityRepository->findByCorporationId($corporationId);
        if ($visibility?->hidesEveryBlueprintFrom($user) === true) {
            return [self::STATE_NO_VISIBILITY, []];
        }

        return [
            self::STATE_KNOWN,
            array_values(array_filter(
                $this->ownedBlueprintRepository->findLibraryLinesByCorporationId($corporationId),
                static fn (array $line): bool => $visibility?->showsBlueprintIn($line['divisionNumber'], $user) ?? true,
            )),
        ];
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param array<int, string> $names
     * @param array<int, string> $divisionNames
     * @param array<int, int> $reactionFormulaTypeIds
     * @return list<BlueprintLibraryRow>
     */
    private function rowsOf(array $lines, string $scope, array $names, array $divisionNames, Character $main, array $reactionFormulaTypeIds): array
    {
        $isCorporate = $scope === self::SCOPE_CORPORATION;
        $rows = [];
        foreach ($lines as $line) {
            $isOriginal = $line['quantity'] !== OwnedBlueprint::COPY_QUANTITY;
            $divisionNumber = $line['divisionNumber'];
            $kind = match (true) {
                isset($reactionFormulaTypeIds[$line['typeId']]) => self::KIND_REACTION,
                $isOriginal => self::KIND_ORIGINAL,
                default => self::KIND_COPY,
            };

            $rows[] = new BlueprintLibraryRow(
                $line['typeId'],
                $names[$line['typeId']] ?? self::UNKNOWN_TYPE_NAME,
                $kind,
                $line['materialEfficiency'],
                $line['timeEfficiency'],
                $kind === self::KIND_COPY ? $line['runs'] : null,
                $scope,
                $isCorporate ? $main->getCorporationName() : $line['ownerName'],
                $line['locationId'],
                $divisionNumber,
                $divisionNumber === null ? null : $divisionNames[$divisionNumber] ?? null,
                $isOriginal && $line['quantity'] > 0 ? $line['quantity'] : 1,
                false,
                null,
                null,
                $line['itemId'],
            );
        }

        return $rows;
    }

    /**
     * @param list<BlueprintLibraryRow> $rows
     * @return list<BlueprintLibraryRow>
     */
    private function flaggedByRunningJob(array $rows): array
    {
        $itemIdsInProgress = array_flip($this->jobRepository->findBlueprintItemIdsInProgress(array_map(
            static fn (BlueprintLibraryRow $row): int => $row->itemId,
            $rows,
        )));

        return array_map(
            static fn (BlueprintLibraryRow $row): BlueprintLibraryRow => isset($itemIdsInProgress[$row->itemId]) ? $row->withRunningJob(true) : $row,
            $rows,
        );
    }

    /**
     * @param list<BlueprintLibraryRow> $rows
     * @return list<BlueprintLibraryRow>
     */
    private static function sorted(array $rows): array
    {
        $names = [];
        $kindRanks = [];
        $materialEfficiencies = [];
        foreach ($rows as $row) {
            $names[] = $row->name;
            $kindRanks[] = self::KIND_RANK[$row->kind];
            $materialEfficiencies[] = -$row->me;
        }
        $positions = array_keys($rows);
        array_multisort($names, SORT_ASC, SORT_STRING, $kindRanks, SORT_ASC, $materialEfficiencies, SORT_ASC, $positions, SORT_ASC, $rows);

        return $rows;
    }
}
