<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Blueprint;

use App\Entity\Character;
use App\Entity\CorpAssetVisibility;
use App\Entity\EveToken;
use App\Entity\OwnedBlueprint;
use App\Entity\Sde\IndustryActivity;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CorpAssetVisibilityRepository;
use App\Repository\OwnedBlueprintRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivityRepository;
use Symfony\Component\Uid\Uuid;

trait BuildsBlueprintLibrary
{
    private const string PERSONAL_SCOPE = 'esi-characters.read_blueprints.v1';
    private const string CORPORATION_SCOPE = 'esi-corporations.read_blueprints.v1';
    private const string MAIN_USER_ID = '0199a1f0-0000-7000-8000-000000357001';
    private const string OTHER_USER_ID = '0199a1f0-0000-7000-8000-000000357002';
    private const int MAIN_CORPORATION_ID = 98_357_001;
    private const string MAIN_CORPORATION_NAME = 'Solberg Industries';
    private const int ALT_CORPORATION_ID = 98_357_002;
    private const int OTHER_CORPORATION_ID = 98_357_003;

    private const int DRAKE_BLUEPRINT = 16_230;
    private const int HAMMERHEAD_II_BLUEPRINT = 17_300;
    private const int VEXOR_BLUEPRINT = 18_400;
    private const int RIFTER_BLUEPRINT = 19_500;
    private const int ATRON_BLUEPRINT = 20_600;
    private const int HURRICANE_BLUEPRINT = 21_700;
    private const int UNKNOWN_BLUEPRINT = 29_900;
    private const int COMPOSITE_REACTION_FORMULA = 46_166;
    private const int POLYMER_REACTION_FORMULA = 46_167;
    private const int VEXOR_NAMESAKE_REACTION_FORMULA = 46_168;
    private const int REACTION_ACTIVITY_ID = 11;

    private const array BLUEPRINT_NAMES = [
        self::DRAKE_BLUEPRINT => 'Drake Blueprint',
        self::HAMMERHEAD_II_BLUEPRINT => 'Hammerhead II Blueprint',
        self::VEXOR_BLUEPRINT => 'Vexor Blueprint',
        self::RIFTER_BLUEPRINT => 'Rifter Blueprint',
        self::ATRON_BLUEPRINT => 'Atron Blueprint',
        self::HURRICANE_BLUEPRINT => 'Hurricane Blueprint',
        self::COMPOSITE_REACTION_FORMULA => 'Composite Reaction Formula',
        self::POLYMER_REACTION_FORMULA => 'Polymer Reaction Formula',
        self::VEXOR_NAMESAKE_REACTION_FORMULA => 'Vexor Blueprint',
    ];

    private static int $nextEveCharacterId = 2_113_357_001;

    private function pilot(string $name, int $corporationId, string $corporationName, array $scopes): Character
    {
        $character = (new Character())
            ->setEveCharacterId(self::$nextEveCharacterId++)
            ->setName($name)
            ->setCorporationId($corporationId)
            ->setCorporationName($corporationName);
        $character->setEveToken((new EveToken())->setScopes($scopes));

        return $character;
    }

    private function userOf(string $userId, Character ...$characters): User
    {
        $user = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, Uuid::fromString($userId));
        foreach ($characters as $character) {
            $user->addCharacter($character);
        }
        $user->setMainCharacter($characters[0]);

        return $user;
    }

    private function personalBlueprint(
        Character $character,
        int $itemId,
        int $typeId,
        int $quantity,
        int $runs,
        int $materialEfficiency,
        int $timeEfficiency,
        int $locationId = 60_003_760,
    ): OwnedBlueprint {
        return (new OwnedBlueprint())
            ->setItemId($itemId)
            ->setTypeId($typeId)
            ->setLocationId($locationId)
            ->setLocationFlag('Hangar')
            ->setQuantity($quantity)
            ->setRuns($runs)
            ->setMaterialEfficiency($materialEfficiency)
            ->setTimeEfficiency($timeEfficiency)
            ->setCharacter($character)
            ->setSyncedAt(new \DateTimeImmutable('2026-11-07 02:00:00'));
    }

    private function corporationBlueprint(
        int $corporationId,
        int $itemId,
        int $typeId,
        int $quantity,
        int $runs,
        int $materialEfficiency,
        int $timeEfficiency,
        ?int $divisionNumber,
        int $locationId = 1_040_000_000_001,
    ): OwnedBlueprint {
        return (new OwnedBlueprint())
            ->setItemId($itemId)
            ->setTypeId($typeId)
            ->setLocationId($locationId)
            ->setLocationFlag($divisionNumber === null ? 'Unlocked' : 'CorpSAG' . $divisionNumber)
            ->setQuantity($quantity)
            ->setRuns($runs)
            ->setMaterialEfficiency($materialEfficiency)
            ->setTimeEfficiency($timeEfficiency)
            ->setCorporationId($corporationId)
            ->setDivisionNumber($divisionNumber)
            ->setSyncedAt(new \DateTimeImmutable('2026-11-07 02:00:00'));
    }

    private function repositoryHolding(array $blueprints): OwnedBlueprintRepository
    {
        $repository = $this->createStub(OwnedBlueprintRepository::class);
        $ofCharacters = static fn (array $characters): array => array_values(array_filter(
            $blueprints,
            static fn (OwnedBlueprint $blueprint): bool => $blueprint->getCharacter() !== null && in_array($blueprint->getCharacter(), $characters, true),
        ));
        $ofCorporation = static fn (int $corporationId): array => array_values(array_filter(
            $blueprints,
            static fn (OwnedBlueprint $blueprint): bool => $blueprint->getCorporationId() === $corporationId,
        ));
        $best = static function (array $held, callable $groupOf): array {
            usort($held, static fn (OwnedBlueprint $left, OwnedBlueprint $right): int => [$right->getMaterialEfficiency(), $right->getTimeEfficiency(), $right->isOriginal(), $left->getItemId()] <=> [$left->getMaterialEfficiency(), $left->getTimeEfficiency(), $left->isOriginal(), $right->getItemId()]);
            $kept = [];
            foreach ($held as $blueprint) {
                $kept[$groupOf($blueprint)] ??= $blueprint;
            }
            ksort($kept);

            return array_values($kept);
        };

        $lineOf = static fn (OwnedBlueprint $blueprint): array => [
            'itemId' => $blueprint->getItemId(),
            'typeId' => $blueprint->getTypeId(),
            'locationId' => $blueprint->getLocationId(),
            'quantity' => $blueprint->getQuantity(),
            'materialEfficiency' => $blueprint->getMaterialEfficiency(),
            'timeEfficiency' => $blueprint->getTimeEfficiency(),
            'runs' => $blueprint->getRuns(),
            'divisionNumber' => $blueprint->getDivisionNumber(),
            'ownerName' => $blueprint->getCharacter()?->getName(),
        ];

        $repository->method('findLibraryLinesByCharacters')->willReturnCallback(static fn (array $characters): array => array_map($lineOf, $ofCharacters($characters)));
        $repository->method('findLibraryLinesByCorporationId')->willReturnCallback(static fn (int $corporationId): array => array_map($lineOf, $ofCorporation($corporationId)));
        $repository->method('findByCharacters')->willReturnCallback($ofCharacters);
        $repository->method('findByCorporationId')->willReturnCallback($ofCorporation);
        $repository->method('findBestUsesByCharacters')->willReturnCallback(
            static fn (array $characters): array => array_map(
                static fn (OwnedBlueprint $blueprint): array => [
                    'typeId' => $blueprint->getTypeId(),
                    'materialEfficiency' => $blueprint->getMaterialEfficiency(),
                    'timeEfficiency' => $blueprint->getTimeEfficiency(),
                    'original' => $blueprint->isOriginal(),
                    'researcherEveCharacterId' => $blueprint->getCharacter()->getEveCharacterId(),
                ],
                $best($ofCharacters($characters), static fn (OwnedBlueprint $blueprint): string => sprintf('%08d', $blueprint->getTypeId())),
            ),
        );
        $repository->method('findBestUsesByCorporationId')->willReturnCallback(
            static fn (int $corporationId): array => array_map(
                static fn (OwnedBlueprint $blueprint): array => [
                    'typeId' => $blueprint->getTypeId(),
                    'divisionNumber' => $blueprint->getDivisionNumber(),
                    'materialEfficiency' => $blueprint->getMaterialEfficiency(),
                    'timeEfficiency' => $blueprint->getTimeEfficiency(),
                    'original' => $blueprint->isOriginal(),
                ],
                $best($ofCorporation($corporationId), static fn (OwnedBlueprint $blueprint): string => sprintf('%08d-%03d', $blueprint->getTypeId(), $blueprint->getDivisionNumber() ?? 999)),
            ),
        );
        $repository->method('findOriginalTypeIdsByCharacters')->willReturnCallback(
            static fn (array $characters): array => array_values(array_unique(array_map(
                static fn (OwnedBlueprint $blueprint): int => $blueprint->getTypeId(),
                array_filter($ofCharacters($characters), static fn (OwnedBlueprint $blueprint): bool => $blueprint->isOriginal()),
            ))),
        );
        $repository->method('findOriginalTypeIdsByCorporationId')->willReturnCallback(
            static fn (int $corporationId): array => array_map(
                static fn (OwnedBlueprint $blueprint): array => ['typeId' => $blueprint->getTypeId(), 'divisionNumber' => $blueprint->getDivisionNumber()],
                array_values(array_filter($ofCorporation($corporationId), static fn (OwnedBlueprint $blueprint): bool => $blueprint->isOriginal())),
            ),
        );

        return $repository;
    }

    /** @param list<int> $itemIdsWithJobInProgress */
    private function jobsInProgressOn(array $itemIdsWithJobInProgress): CachedIndustryJobRepository
    {
        $repository = $this->createStub(CachedIndustryJobRepository::class);
        $repository->method('findBlueprintItemIdsInProgress')->willReturnCallback(
            static fn (array $itemIds): array => array_values(array_intersect($itemIds, $itemIdsWithJobInProgress)),
        );

        return $repository;
    }

    private function visibilityOf(array $visibleDivisionsByCorporationId, bool $sharesBlueprintsOfHiddenDivisions = false): CorpAssetVisibilityRepository
    {
        $repository = $this->createStub(CorpAssetVisibilityRepository::class);
        $repository->method('findByCorporationId')->willReturnCallback(
            static fn (int $corporationId): ?CorpAssetVisibility => isset($visibleDivisionsByCorporationId[$corporationId])
                ? (new CorpAssetVisibility())
                    ->setCorporationId($corporationId)
                    ->setVisibleDivisions($visibleDivisionsByCorporationId[$corporationId])
                    ->setShareBlueprintsOfHiddenDivisions($sharesBlueprintsOfHiddenDivisions)
                : null,
        );

        return $repository;
    }

    /** @param array<int, array<int, string>> $divisionNamesByCorporationId */
    private function divisionsNamed(array $divisionNamesByCorporationId = []): CachedAssetRepository
    {
        $repository = $this->createStub(CachedAssetRepository::class);
        $repository->method('findDistinctDivisions')->willReturnCallback(
            static fn (int $corporationId): array => $divisionNamesByCorporationId[$corporationId] ?? [],
        );

        return $repository;
    }

    /** @param list<int> $reactionFormulaTypeIds */
    private function reactionFormulas(array $reactionFormulaTypeIds = []): IndustryActivityRepository
    {
        $repository = $this->createStub(IndustryActivityRepository::class);
        $repository->method('findTypeIdsByActivityId')->willReturnCallback(
            static fn (int $activityId): array => $activityId === self::REACTION_ACTIVITY_ID ? $reactionFormulaTypeIds : [],
        );
        $repository->method('findByTypeIdsAndActivityIds')->willReturnCallback(
            static function (array $typeIds, array $activityIds) use ($reactionFormulaTypeIds): array {
                $activities = [];
                foreach (array_intersect($typeIds, $reactionFormulaTypeIds) as $typeId) {
                    if (in_array(self::REACTION_ACTIVITY_ID, $activityIds, true)) {
                        $activities[$typeId . '-' . self::REACTION_ACTIVITY_ID] = (new IndustryActivity())->setTypeId($typeId)->setActivityId(self::REACTION_ACTIVITY_ID);
                    }
                }

                return $activities;
            },
        );

        return $repository;
    }

    /** @param array<string, int> $productTypeIdsByBlueprintAndActivity keyed "blueprintTypeId-activityId" */
    private function productsOf(array $productTypeIdsByBlueprintAndActivity = []): IndustryActivityProductRepository
    {
        $repository = $this->createStub(IndustryActivityProductRepository::class);
        $repository->method('findBlueprintTypeIdsProducing')->willReturnCallback(
            static function (array $productTypeIds, array $activityIds) use ($productTypeIdsByBlueprintAndActivity): array {
                $blueprintTypeIds = [];
                foreach ($productTypeIdsByBlueprintAndActivity as $key => $productTypeId) {
                    [$blueprintTypeId, $activityId] = array_map('intval', explode('-', $key));
                    if (in_array($productTypeId, $productTypeIds, true) && in_array($activityId, $activityIds, true)) {
                        $blueprintTypeIds[$blueprintTypeId] = $blueprintTypeId;
                    }
                }

                return array_values($blueprintTypeIds);
            },
        );
        $repository->method('findProductsForBlueprints')->willReturnCallback(
            static function (array $blueprintTypeIds, array $activityIds) use ($productTypeIdsByBlueprintAndActivity): array {
                $products = [];
                foreach ($productTypeIdsByBlueprintAndActivity as $key => $productTypeId) {
                    [$blueprintTypeId, $activityId] = array_map('intval', explode('-', $key));
                    if (in_array($blueprintTypeId, $blueprintTypeIds, true) && in_array($activityId, $activityIds, true)) {
                        $products[$key] = (new IndustryActivityProduct())
                            ->setTypeId($blueprintTypeId)
                            ->setActivityId($activityId)
                            ->setProductTypeId($productTypeId)
                            ->setQuantity(1);
                    }
                }

                return $products;
            },
        );

        return $repository;
    }
}
