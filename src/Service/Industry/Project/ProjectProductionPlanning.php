<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Entity\User;
use App\Enum\IndustryActivityType;
use App\Industry\Application\Decryptors;
use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Application\OwnedBlueprintUse;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\ProductionPlanning;
use App\Industry\Application\ProductionPlanRequest;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StoredPlans;
use App\Industry\Application\StructureSelectionPolicy;
use App\Industry\Application\UnstoredPlans;
use App\Industry\Application\UserProductionStructures;
use App\Industry\Domain\BlueprintEfficiency;
use App\Industry\Domain\Decryptor;
use App\Industry\Domain\InventionOutcome;
use App\Industry\Domain\Isk;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\PlanTarget;
use App\Industry\Domain\ProductionPlanner;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Industry\CourierHubSettings;
use App\Service\Memory\ReadScopeMemory;
use Doctrine\ORM\EntityManagerInterface;

class ProjectProductionPlanning
{
    private const string OWNED_BLUEPRINTS = 'owned-blueprints-by-product';
    private const string INVENTIONS = 'invention-by-product';

    public function __construct(
        private readonly ProductionPlanning $productionPlanning,
        private readonly UserProductionStructures $userStructures,
        private readonly EntityManagerInterface $entityManager,
        private readonly InventionCatalog $inventionCatalog,
        private readonly IndustryActivityProductRepository $activityProductRepository,
        private readonly IndustryProjectContributionRepository $contributionRepository,
        private readonly IndustryUserSettingsRepository $settingsRepository,
        private readonly OriginalBlueprintFinder $originalBlueprintFinder,
        private readonly Decryptors $decryptors,
        private readonly ReadScopeMemory $memory = new ReadScopeMemory(),
        private readonly StoredPlans $storedPlans = new UnstoredPlans(),
    ) {
    }

    public function planOf(IndustryProject $project, User $owner): PlannedProduction
    {
        return $this->planWithIntermediateStockOf($project, $owner, []);
    }

    /**
     * @param array<int, int> $stockByTypeId
     */
    public function planWithIntermediateStockOf(IndustryProject $project, User $owner, array $stockByTypeId): PlannedProduction
    {
        $targetTypeIds = array_flip(array_map(static fn (IndustryProjectProduct $item): int => $item->getTypeId(), $project->getItems()->toArray()));
        $startingStockByTypeId = $this->contributionRepository->findIntermediateStockByTypeId($project);
        foreach (array_diff_key($stockByTypeId, $targetTypeIds) as $typeId => $quantity) {
            $startingStockByTypeId[$typeId] = isset($startingStockByTypeId[$typeId]) ? max($startingStockByTypeId[$typeId], $quantity) : $quantity;
        }

        return $this->plannedProductionOf($project, $owner, $startingStockByTypeId, $this->ownedBlueprintsOf($owner));
    }

    /**
     * @param array<int, int>               $stockByTypeId
     * @param array<int, OwnedBlueprintUse> $ownedBlueprints by product typeId
     */
    public function plannedProductionOf(IndustryProject $project, User $owner, array $stockByTypeId, array $ownedBlueprints): PlannedProduction
    {
        return $this->plannedProductionWithBlacklistOf(
            $project,
            $owner,
            $stockByTypeId,
            $ownedBlueprints,
            array_values($project->getBlacklistTypeIds()),
        );
    }

    /**
     * @param list<int> $boughtTypeIds types bought on top of the imposed purchases of the project groups, replacing the blacklisted types of the project
     */
    public function planWithPurchasesOf(IndustryProject $project, User $owner, array $boughtTypeIds): PlannedProduction
    {
        return $this->plannedProductionWithBlacklistOf(
            $project,
            $owner,
            $this->contributionRepository->findIntermediateStockByTypeId($project),
            $this->ownedBlueprintsOf($owner),
            $boughtTypeIds,
        );
    }

    /**
     * @param array<int, int>               $stockByTypeId
     * @param array<int, OwnedBlueprintUse> $ownedBlueprints by product typeId
     * @param list<int>                     $blacklistTypeIds
     */
    private function plannedProductionWithBlacklistOf(IndustryProject $project, User $owner, array $stockByTypeId, array $ownedBlueprints, array $blacklistTypeIds): PlannedProduction
    {
        $blacklistedTypeIds = $this->resolveBlacklistedTypeIds($project->getBlacklistGroupIds(), $blacklistTypeIds);

        $structures = $this->structuresOf($owner);

        try {
            return $this->memory->within(function () use ($project, $owner, $stockByTypeId, $ownedBlueprints, $blacklistedTypeIds, $structures): PlannedProduction {
                $request = new ProductionPlanRequest(
                    $this->targetsOf($project, $stockByTypeId),
                    $structures,
                    $this->favoriteSystemsOf($owner),
                    $blacklistedTypeIds,
                    array_map(static fn (int $stock): Quantity => new Quantity($stock), $stockByTypeId),
                    new StructureSelectionPolicy($project->isAcceptsOutsideFavoriteSystem(), new Isk($project->getMinimumOutsideSaving())),
                    $ownedBlueprints,
                    $this->workStructuresOf($project, $structures),
                    $this->inventedCopyRunsOf($project),
                    $project->isFixedRuns(),
                );
                $compute = fn (): PlannedProduction => $this->productionPlanning->planWithStructuresOf($request);

                return $this->isPlanStorable($project)
                    ? $this->storedPlans->remember($project->getId()->toRfc4122(), $this->idOf($owner), $request, $compute)
                    : $compute();
            });
        } catch (\DomainException $e) {
            throw new \RuntimeException($e->getMessage(), 0, $e);
        }
    }

    private function isPlanStorable(IndustryProject $project): bool
    {
        return $project->isFixedRuns() && !$project->isAcceptsOutsideFavoriteSystem();
    }

    /**
     * @return array<int, Runs> by product typeId
     */
    private function inventedCopyRunsOf(IndustryProject $project): array
    {
        if ($project->isExcludesInvention()) {
            return [];
        }

        $declaredRunsByProductTypeId = $project->declaredRunsByProductTypeId();
        $decryptorTypeIds = $project->inventionDecryptorsByProductTypeId();
        $sourceTypeIds = $project->inventionSourcesByProductTypeId();
        $copyRuns = [];
        foreach ($project->getItems() as $item) {
            $productTypeId = $item->getTypeId();
            if (isset($copyRuns[$productTypeId]) || ($declaredRunsByProductTypeId[$productTypeId] ?? 0) > 0) {
                continue;
            }
            $invention = $this->inventionOf($productTypeId, $sourceTypeIds[$productTypeId] ?? null);
            if (null === $invention) {
                continue;
            }
            $copyRuns[$productTypeId] = InventionOutcome::of($invention->baseRuns, $this->decryptorChosenFor($productTypeId, $decryptorTypeIds))->runs;
        }

        return $copyRuns;
    }

    /**
     * @param list<ProductionStructure> $structures
     *
     * @return array<string, ProductionStructure> by WorkType value, without the structures the owner no longer has
     */
    private function workStructuresOf(IndustryProject $project, array $structures): array
    {
        $structuresById = [];
        foreach ($structures as $structure) {
            $structuresById[$structure->id] = $structure;
        }

        $workStructures = [];
        foreach ($project->getWorkStations() as $workType => $choice) {
            if (isset($structuresById[$choice['structureId']])) {
                $workStructures[$workType] = $structuresById[$choice['structureId']];
            }
        }

        return $workStructures;
    }

    /**
     * @return array<int, OwnedBlueprintUse> by product typeId
     */
    public function ownedBlueprintsOf(User $owner): array
    {
        return $this->memory->remember(self::OWNED_BLUEPRINTS, spl_object_id($owner), fn (): array => $this->readOwnedBlueprintsOf($owner));
    }

    /**
     * @return array<int, OwnedBlueprintUse> by product typeId
     */
    private function readOwnedBlueprintsOf(User $owner): array
    {
        $usesByBlueprint = $this->originalBlueprintFinder->bestUsesOwnedBy($owner);
        if ([] === $usesByBlueprint) {
            return [];
        }

        $products = $this->activityProductRepository->findProductsForBlueprints(
            array_keys($usesByBlueprint),
            [IndustryActivityType::Manufacturing->value, IndustryActivityType::Reaction->value],
        );

        $usesByProduct = [];
        foreach ($products as $product) {
            $use = $usesByBlueprint[$product->getTypeId()];
            $productTypeId = $product->getProductTypeId();
            if (!isset($usesByProduct[$productTypeId]) || $use->isBetterThan($usesByProduct[$productTypeId])) {
                $usesByProduct[$productTypeId] = $use;
            }
        }

        return $usesByProduct;
    }

    /**
     * @return list<ProductionStructure>
     */
    public function structuresOf(User $owner): array
    {
        return $this->userStructures->configuredBy($this->idOf($owner));
    }

    public function favoriteSystemsOf(User $owner): FavoriteSystems
    {
        $settings = $this->settingsRepository->findOneBy(['user' => $owner]);

        return new FavoriteSystems(
            $settings?->getFavoriteManufacturingSystemId(),
            $settings?->getFavoriteReactionSystemId(),
            CourierHubSettings::resolve($settings),
        );
    }

    /**
     * @param array<int, int> $stockByTypeId
     * @return list<PlanTarget>
     */
    private function targetsOf(IndustryProject $project, array $stockByTypeId): array
    {
        $groups = $this->targetGroupsOf($project);
        $runsLeft = $this->runsLeftByGroup($project, $groups, $stockByTypeId);
        $targets = [];
        foreach ($groups as $index => $group) {
            $runs = $runsLeft[$index];
            if (0 === $runs) {
                continue;
            }
            $targets[] = new PlanTarget($group->typeId, new Runs($runs), $group->efficiency);
        }

        return $targets;
    }

    /**
     * @return list<IdenticalProductGroup>
     */
    public function targetGroupsOf(IndustryProject $project): array
    {
        $groups = [];
        foreach ($project->getItems() as $lineIndex => $item) {
            $efficiency = $this->targetEfficiencyOf($item);
            $key = $project->isFixedRuns()
                ? \sprintf('line:%d', $lineIndex)
                : \sprintf('%d:%d:%d', $item->getTypeId(), $efficiency->materialEfficiency->value, $efficiency->timeEfficiency->value);
            $groups[$key] = new IdenticalProductGroup(
                $item->getTypeId(),
                $groups[$key]->typeName ?? $item->getTypeName(),
                ($groups[$key]->runs ?? 0) + $item->getRuns(),
                $efficiency,
            );
        }

        return array_values($groups);
    }

    private function targetEfficiencyOf(IndustryProjectProduct $item): BlueprintEfficiency
    {
        $isReaction = $this->activityProductRepository->producerOf($item->getTypeId())->getActivityId() === IndustryActivityType::Reaction->value;
        $materialEfficiency = $isReaction ? ProductionPlanner::REACTION_EFFICIENCY_LEVEL : $item->getMeLevel();
        $timeEfficiency = $isReaction ? ProductionPlanner::REACTION_EFFICIENCY_LEVEL : $item->getTeLevel();

        return new BlueprintEfficiency(new MaterialEfficiency($materialEfficiency), new TimeEfficiency($timeEfficiency));
    }

    /**
     * @param list<IdenticalProductGroup> $groups
     * @param array<int, int>             $stockByTypeId
     *
     * @return list<int> runs left of each group, in the order of the groups
     */
    public function runsLeftByGroup(IndustryProject $project, array $groups, array $stockByTypeId): array
    {
        $runsLeft = [];
        foreach ($groups as $group) {
            $runs = $this->runsLeftAfterStock($group, $stockByTypeId);
            $runsLeft[] = $runs;

            if ($project->isFixedRuns() && isset($stockByTypeId[$group->typeId])) {
                $unitsTaken = ($group->runs - $runs) * $this->activityProductRepository->producerOf($group->typeId)->getQuantity();
                $stockByTypeId[$group->typeId] = max(0, $stockByTypeId[$group->typeId] - $unitsTaken);
            }
        }

        return $runsLeft;
    }

    /**
     * @param array<int, int> $stockByTypeId
     */
    public function runsLeftAfterStock(IdenticalProductGroup $group, array $stockByTypeId): int
    {
        $unitsPerRun = $this->activityProductRepository->producerOf($group->typeId)->getQuantity();
        $stock = isset($stockByTypeId[$group->typeId]) ? $stockByTypeId[$group->typeId] : 0;

        return max(0, (int) ceil(($group->runs * $unitsPerRun - $stock) / $unitsPerRun));
    }

    public function isReaction(int $typeId): bool
    {
        return $this->activityProductRepository->producerOf($typeId)->getActivityId() === IndustryActivityType::Reaction->value;
    }

    private function inventionOf(int $productTypeId, ?int $sourceTypeId): ?InventionRecipe
    {
        return $this->memory->remember(
            self::INVENTIONS,
            \sprintf('%d:%s', $productTypeId, $sourceTypeId),
            fn (): ?InventionRecipe => $this->inventionCatalog->inventionOf($productTypeId, $sourceTypeId),
        );
    }

    /**
     * @param array<int, int> $decryptorTypeIdByProductTypeId
     */
    private function decryptorChosenFor(int $productTypeId, array $decryptorTypeIdByProductTypeId): ?Decryptor
    {
        $decryptorTypeId = $decryptorTypeIdByProductTypeId[$productTypeId] ?? null;
        if (null === $decryptorTypeId) {
            return null;
        }

        return $this->decryptors->ofType($decryptorTypeId)
            ?? throw new \RuntimeException(\sprintf('The decryptor %d chosen for the invention of type %d is not in the SDE.', $decryptorTypeId, $productTypeId));
    }

    /**
     * Resolve blacklisted group IDs and type IDs into a flat array of type IDs.
     * Same logic as IndustryBlacklistService but using project-level data instead of user data.
     *
     * @param int[] $groupIds
     * @param int[] $typeIds
     * @return list<int>
     */
    private function resolveBlacklistedTypeIds(array $groupIds, array $typeIds): array
    {
        $resolved = $typeIds;

        if (!empty($groupIds)) {
            $conn = $this->entityManager->getConnection();
            $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
            $rows = $conn->fetchAllAssociative(
                "SELECT type_id FROM sde_inv_types WHERE group_id IN ({$placeholders}) AND published = true",
                array_values($groupIds),
            );
            foreach ($rows as $row) {
                $resolved[] = (int) $row['type_id'];
            }
        }

        return array_values(array_unique($resolved));
    }

    private function idOf(User $owner): string
    {
        $ownerId = $owner->getId() ?? throw new \LogicException('A user without id has no configured structure.');

        return $ownerId->toRfc4122();
    }
}
