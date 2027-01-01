<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryStructureConfig;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Enum\IndustryActivityType;
use App\Exception\InventionProbabilityMissingException;
use App\Exception\PlanComputationInProgress;
use App\Exception\TypeMissingFromSdeException;
use App\Industry\Application\BlueprintCopyPacking;
use App\Industry\Application\BomLineKey;
use App\Industry\Application\BomReconciliation;
use App\Industry\Application\Decryptors;
use App\Industry\Application\ExistingBomLine;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Application\OwnedBlueprintUse;
use App\Industry\Application\PlannedBomLine;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\StructureChoice;
use App\Industry\Application\StructureChoiceStatus;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\BlueprintEfficiency;
use App\Industry\Domain\Decryptor;
use App\Industry\Domain\Intermediate;
use App\Industry\Domain\InventionAttempts;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Plan;
use App\Industry\Domain\ProductionPlanner;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivityRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\JitaMarketService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @phpstan-type JobLine array{typeId: int, typeName: string, runs: int, meLevel: int, teLevel: int, activityType: string, jobGroup: string, parentTypeId: int|null, outputPerRun: int, plannedStructureId: string|null, plannedStructureStatus: string|null, surplusQuantity: int|null}
 */
class ProjectBomBuilder
{
    public const int MAX_BOM_LINES = 5000;

    private const string COPY_LINE_KEY_FORMAT = '%d:copy:%s';
    private const string COPY_LINE_INDEX_PATTERN = '\d+';

    public function __construct(
        private readonly ProjectProductionPlanning $projectPlanning,
        private readonly JitaMarketService $jitaMarketService,
        private readonly EntityManagerInterface $entityManager,
        private readonly InventionCatalog $inventionCatalog,
        private readonly IndustryActivityProductRepository $activityProductRepository,
        private readonly IndustryActivityRepository $activityRepository,
        private readonly IndustryProjectContributionRepository $contributionRepository,
        private readonly OriginalBlueprintFinder $originalBlueprintFinder,
        private readonly Decryptors $decryptors,
        private readonly BlueprintCatalog $blueprintCatalog,
        private readonly ProjectInventorSkills $inventorSkills,
        private readonly BomReconciliation $bomReconciliation,
    ) {
    }

    public function buildBom(IndustryProject $project, User $owner, bool $refuseToDropWorkedLines = false, bool $releaseContributedLines = false): void
    {
        if ($project->isCompleted()) {
            throw new \RuntimeException('The BOM of a completed project cannot be rebuilt.');
        }

        if ($project->isPlanComputing()) {
            throw new PlanComputationInProgress();
        }

        $stockByTypeId = $this->contributionRepository->findIntermediateStockByTypeId($project);
        $ownedBlueprints = $this->projectPlanning->ownedBlueprintsOf($owner);
        $plannedProduction = $this->projectPlanning->plannedProductionOf($project, $owner, $stockByTypeId, $ownedBlueprints);
        $plan = $plannedProduction->plan;
        $producers = $this->producersOf($plan);
        $coveredIntermediateTypeIds = array_keys(array_filter($plan->intermediates, static fn (Intermediate $intermediate): bool => [] === $intermediate->jobs));
        $typeNames = $this->sdeTypeNames(array_values(array_unique([
            ...array_map(static fn (Job $job): int => $job->productTypeId, $plan->jobs),
            ...array_keys($plan->leaves),
            ...$coveredIntermediateTypeIds,
        ])));

        $materialAggregation = [];
        foreach ($plan->leaves as $typeId => $quantity) {
            $materialAggregation[$typeId] = ['typeName' => $typeNames[$typeId], 'quantity' => $quantity->value];
        }
        $jobAggregation = $this->jobLinesOf($plannedProduction, $producers, $typeNames, $owner);

        $this->replaceT2BlueprintCopiesByInventions($materialAggregation, $jobAggregation, $plannedProduction->copyStructureChoice ?? throw new \LogicException('A planned production has no copy structure choice.'), $project->declaredRunsByProductTypeId(), $project->isExcludesInvention(), $project->inventionDecryptorsByProductTypeId(), $project->inventionSourcesByProductTypeId(), $project->getInventionInventor());

        $consumedStockByTypeId = $this->consumedStockByTypeId($project, $plan, $stockByTypeId);
        $coveredLines = $this->coveredLinesOf($project, $plan, $coveredIntermediateTypeIds, $stockByTypeId, $consumedStockByTypeId, $ownedBlueprints, $typeNames);

        $bomLineCount = count($materialAggregation) + count($jobAggregation) + count($coveredLines);
        if ($bomLineCount > self::MAX_BOM_LINES) {
            throw new \RuntimeException(sprintf('The production plan has %d BOM lines, above the limit of %d BOM lines per project.', $bomLineCount, self::MAX_BOM_LINES));
        }

        $materialTypeIds = array_keys($materialAggregation);
        $prices = !empty($materialTypeIds)
            ? $this->jitaMarketService->getCheapestPercentilePrices($materialTypeIds)
            : [];

        $plannedLines = [];

        foreach ($materialAggregation as $typeId => $matData) {
            $bomItem = new IndustryProjectBomLine();
            $bomItem->setTypeId($typeId);
            $bomItem->setTypeName($matData['typeName']);
            $bomItem->setRequiredQuantity($matData['quantity']);
            $bomItem->setIsJob(false);
            $bomItem->setEstimatedPrice($prices[$typeId] ?? null);
            $plannedLines[] = $bomItem;
        }

        foreach ($jobAggregation as $jobData) {
            $bomItem = new IndustryProjectBomLine();
            $bomItem->setTypeId($jobData['typeId']);
            $bomItem->setTypeName($jobData['typeName']);
            $bomItem->setRequiredQuantity(
                in_array($jobData['activityType'], ['manufacturing', 'reaction'], true) ? $jobData['runs'] * $jobData['outputPerRun'] : $jobData['runs'],
            );
            $bomItem->setIsJob(true);
            $bomItem->setJobGroup($jobData['jobGroup']);
            $bomItem->setActivityType($jobData['activityType']);
            $bomItem->setMeLevel($jobData['meLevel']);
            $bomItem->setTeLevel($jobData['teLevel']);
            $bomItem->setRuns($jobData['runs']);
            $bomItem->setParentTypeId($jobData['parentTypeId']);
            $bomItem->setPlannedStructureId($jobData['plannedStructureId']);
            $bomItem->setPlannedStructureStatus($jobData['plannedStructureStatus']);
            $bomItem->setSurplusQuantity($jobData['surplusQuantity']);
            $plannedLines[] = $bomItem;
        }

        $this->addConsumedStockToTheLargestJobLines($plannedLines, $consumedStockByTypeId);

        $this->reconcileBomLines($project, $owner, [...$plannedLines, ...$coveredLines], $refuseToDropWorkedLines, $releaseContributedLines);
        $project->markPlanReady();
    }

    /**
     * @param list<IndustryProjectBomLine> $plannedLines
     */
    private function reconcileBomLines(IndustryProject $project, User $owner, array $plannedLines, bool $refuseToDropWorkedLines, bool $releaseContributedLines): void
    {
        $contributedLineIds = $this->contributedLineIdsOf($project);

        $existingLines = [];
        foreach ($project->getBomItems() as $line) {
            $existingLines[$line->getId()->toRfc4122()] = $line;
        }

        $plannedSnapshots = array_map(
            fn (IndustryProjectBomLine $line): PlannedBomLine => new PlannedBomLine($this->lineKeyOf($line), $line->getTypeName(), $this->runsOf($line), $line->getRequiredQuantity()),
            $plannedLines,
        );

        $plan = $this->bomReconciliation->decide($this->existingSnapshotsOf($existingLines, $contributedLineIds, null), $plannedSnapshots, false);

        if ($refuseToDropWorkedLines) {
            $plan = $this->bomReconciliation->decide(
                $this->existingSnapshotsOf($existingLines, $contributedLineIds, array_flip(array_column($plan->updates, 'existingId'))),
                $plannedSnapshots,
                true,
                $releaseContributedLines,
            );
        }

        $runningStructureIds = $this->runningStructureIdsOfLaunchedLines(
            array_map(static fn (array $update): IndustryProjectBomLine => $existingLines[$update['existingId']], $plan->updates),
            $owner,
        );
        foreach ($plan->updates as ['existingId' => $existingId, 'plannedIndex' => $plannedIndex]) {
            $this->updateLineInPlace($existingLines[$existingId], $plannedLines[$plannedIndex], $runningStructureIds);
        }
        foreach ($plan->additions as $plannedIndex) {
            $project->addBomLine($plannedLines[$plannedIndex]);
        }
        foreach ($plan->removals as $existingId) {
            $project->dropBomLine($existingLines[$existingId]);
        }
        foreach ($plan->releases as $existingId) {
            $existingLines[$existingId]->setRequiredQuantity(0);
        }
    }

    /**
     * @param array<string, IndustryProjectBomLine> $existingLines
     * @param array<string, int>                    $contributedLineIds
     * @param array<string, int>|null               $matchedLineIds
     *
     * @return list<ExistingBomLine>
     */
    private function existingSnapshotsOf(array $existingLines, array $contributedLineIds, ?array $matchedLineIds): array
    {
        $snapshots = [];
        foreach ($existingLines as $id => $line) {
            $snapshots[] = $this->existingSnapshotOf($line, isset($contributedLineIds[$id]), null === $matchedLineIds ? null : isset($matchedLineIds[$id]));
        }

        return $snapshots;
    }

    private function existingSnapshotOf(IndustryProjectBomLine $line, bool $carriesContribution, ?bool $matchedByThePlan): ExistingBomLine
    {
        $hasLinkedWork = false;
        $linkedRuns = 0;
        $markedRuns = null;
        if (false === $matchedByThePlan) {
            $hasLinkedWork = !$line->getJobMatches()->isEmpty() || !$line->getPurchases()->isEmpty() || null !== $line->getMark();
        }
        if (true === $matchedByThePlan) {
            $linkedRuns = array_sum(array_map(static fn (IndustryProjectJobMatch $match): int => $match->getRuns(), $line->getJobMatches()->toArray()));
            $markedRuns = $line->getMark()?->getRuns();
        }

        return new ExistingBomLine(
            $line->getId()->toRfc4122(),
            $this->lineKeyOf($line),
            $line->getTypeName(),
            $this->runsOf($line),
            $line->getRequiredQuantity(),
            $line->getFulfilledQuantity(),
            $line->isJob(),
            $carriesContribution,
            $hasLinkedWork,
            $linkedRuns,
            $markedRuns,
        );
    }

    /**
     * @return array<string, int>
     */
    private function contributedLineIdsOf(IndustryProject $project): array
    {
        if ($project->getBomItems()->isEmpty()) {
            return [];
        }

        return array_flip($this->contributionRepository->findContributedBomItemIds($project));
    }

    private function runsOf(IndustryProjectBomLine $line): int
    {
        return $line->getRuns() ?? 0;
    }

    private function lineKeyOf(IndustryProjectBomLine $line): string
    {
        if (!$line->isJob()) {
            return BomLineKey::material($line->getTypeId());
        }

        return BomLineKey::job(
            $line->getTypeId(),
            $line->getActivityType() ?? '',
            $line->getJobGroup() ?? '',
            $line->getMeLevel() ?? 0,
            $line->getTeLevel() ?? 0,
        );
    }

    /**
     * @param array<string, string|null> $runningStructureIds by launched line id, the structure where its jobs run
     */
    private function updateLineInPlace(IndustryProjectBomLine $line, IndustryProjectBomLine $plannedLine, array $runningStructureIds): void
    {
        $line->setTypeName($plannedLine->getTypeName());
        $line->setRequiredQuantity($plannedLine->getRequiredQuantity());

        if ($line->isJob()) {
            $line->setRuns($plannedLine->getRuns());
            $line->setParentTypeId($plannedLine->getParentTypeId());
            $line->setSurplusQuantity($plannedLine->getSurplusQuantity());

            $lineId = $line->getId()->toRfc4122();
            if (!\array_key_exists($lineId, $runningStructureIds)) {
                $line->setPlannedStructureId($plannedLine->getPlannedStructureId());
                $line->setPlannedStructureStatus($plannedLine->getPlannedStructureStatus());

                return;
            }

            $runningStructureId = $runningStructureIds[$lineId];
            if (null !== $runningStructureId && $runningStructureId !== $line->getPlannedStructureId()) {
                $line->setPlannedStructureId($runningStructureId);
                $line->setPlannedStructureStatus($this->plannedStructureStatusOf(StructureChoiceStatus::Assigned));
            }

            return;
        }

        $line->setEstimatedPrice($plannedLine->getEstimatedPrice());
    }

    /**
     * @param list<IndustryProjectBomLine> $lines
     *
     * @return array<string, string|null> structure id of the owner where the latest job of each launched line runs, null when that station is not one of the owner structures
     */
    private function runningStructureIdsOfLaunchedLines(array $lines, User $owner): array
    {
        $launchedLines = array_filter($lines, static fn (IndustryProjectBomLine $line): bool => $line->isJob() && !$line->getJobMatches()->isEmpty());
        if ([] === $launchedLines) {
            return [];
        }

        $structureIdByLocationId = [];
        foreach ($this->entityManager->getRepository(IndustryStructureConfig::class)->findBy(['user' => $owner, 'isDeleted' => false]) as $structure) {
            if (null !== $structure->getLocationId()) {
                $structureIdByLocationId[$structure->getLocationId()] = $structure->getId()->toRfc4122();
            }
        }

        $runningStructureIds = [];
        foreach ($launchedLines as $line) {
            $matches = array_filter($line->getJobMatches()->toArray(), static fn (IndustryProjectJobMatch $match): bool => null !== $match->getFacilityId());
            usort($matches, static fn (IndustryProjectJobMatch $left, IndustryProjectJobMatch $right): int => $right->getMatchedAt() <=> $left->getMatchedAt());
            $facilityId = [] === $matches ? null : $matches[0]->getFacilityId();
            $runningStructureIds[$line->getId()->toRfc4122()] = null === $facilityId ? null : ($structureIdByLocationId[$facilityId] ?? null);
        }

        return $runningStructureIds;
    }

    /**
     * @return array<int, IndustryActivityProduct> by product typeId
     */
    private function producersOf(Plan $plan): array
    {
        $producers = [];
        foreach ($plan->jobs as $job) {
            $producers[$job->productTypeId] ??= $this->activityProductRepository->producerOf($job->productTypeId);
        }

        return $producers;
    }

    /**
     * @param array<int, IndustryActivityProduct> $producers
     * @param array<int, string>                  $typeNames
     * @return array<int|string, JobLine>
     */
    private function jobLinesOf(PlannedProduction $plannedProduction, array $producers, array $typeNames, User $owner): array
    {
        $plan = $plannedProduction->plan;
        $componentJobIds = [];
        foreach ($plan->intermediates as $intermediate) {
            foreach ($intermediate->jobs as $job) {
                $componentJobIds[spl_object_id($job)] = true;
            }
        }

        $firstConsumerByMaterial = $this->firstConsumerByMaterialOf($plan);

        $lines = [];
        foreach ($plan->jobs as $job) {
            $isComponent = isset($componentJobIds[spl_object_id($job)]);
            $structureChoice = $plannedProduction->structureChoiceFor($job->productTypeId, $job->activity)
                ?? throw new \LogicException(\sprintf('Job of product %d has no structure choice.', $job->productTypeId));
            $lines[] = [
                'typeId' => $job->productTypeId,
                'typeName' => $typeNames[$job->productTypeId],
                'runs' => $job->runs->value,
                'meLevel' => $job->materialEfficiency->value,
                'teLevel' => $job->timeEfficiency->value,
                'activityType' => $this->activityTypeOf($job->activity),
                'jobGroup' => $isComponent ? 'component' : 'final',
                'parentTypeId' => $isComponent
                    ? $firstConsumerByMaterial[$job->productTypeId] ?? throw new \LogicException(\sprintf('Intermediate %d is consumed by no job of the plan.', $job->productTypeId))
                    : null,
                'outputPerRun' => $producers[$job->productTypeId]->getQuantity(),
                'plannedStructureId' => $structureChoice->structure?->id,
                'plannedStructureStatus' => $this->plannedStructureStatusOf($structureChoice->status),
                'surplusQuantity' => $isComponent ? $plan->intermediates[$job->productTypeId]->surplus->value : null,
            ];
        }

        return $lines + $this->copyLinesOf($lines, $producers, $owner, $plannedProduction->copyStructureChoice ?? throw new \LogicException('A planned production has no copy structure choice.'));
    }

    /**
     * @return array<int, int> consumer product typeId by material typeId
     */
    private function firstConsumerByMaterialOf(Plan $plan): array
    {
        $firstConsumerByMaterial = [];
        foreach ($plan->jobs as $consumer) {
            foreach (array_keys($consumer->materials) as $materialTypeId) {
                $firstConsumerByMaterial[$materialTypeId] ??= $consumer->productTypeId;
            }
        }

        return $firstConsumerByMaterial;
    }

    /**
     * @param array<int, int> $stockByTypeId
     * @return array<int, int> by typeId
     */
    private function consumedStockByTypeId(IndustryProject $project, Plan $plan, array $stockByTypeId): array
    {
        $finalDemandByTypeId = [];
        foreach ($project->getItems() as $item) {
            $demand = $item->getRuns() * $this->activityProductRepository->producerOf($item->getTypeId())->getQuantity();
            $finalDemandByTypeId[$item->getTypeId()] = isset($finalDemandByTypeId[$item->getTypeId()]) ? $finalDemandByTypeId[$item->getTypeId()] + $demand : $demand;
        }

        $consumedStockByTypeId = [];
        foreach ($finalDemandByTypeId as $typeId => $demand) {
            if (isset($stockByTypeId[$typeId])) {
                $consumedStockByTypeId[$typeId] = min($stockByTypeId[$typeId], $demand);
            }
        }
        foreach ($plan->intermediates as $typeId => $intermediate) {
            $consumedStockByTypeId[$typeId] = $intermediate->consumedStock->value;
        }

        return $consumedStockByTypeId;
    }

    /**
     * @param list<IndustryProjectBomLine> $plannedLines
     * @param array<int, int>              $consumedStockByTypeId
     */
    private function addConsumedStockToTheLargestJobLines(array $plannedLines, array $consumedStockByTypeId): void
    {
        $largestLineByTypeId = [];
        foreach ($plannedLines as $line) {
            if (!$line->isManufacturingOrReactionJob() || $line->isCoveredByStock() || !isset($consumedStockByTypeId[$line->getTypeId()])) {
                continue;
            }
            $largest = $largestLineByTypeId[$line->getTypeId()] ?? null;
            if (null === $largest || $line->getRuns() > $largest->getRuns()) {
                $largestLineByTypeId[$line->getTypeId()] = $line;
            }
        }

        foreach ($largestLineByTypeId as $typeId => $line) {
            $line->setRequiredQuantity($line->getRequiredQuantity() + $consumedStockByTypeId[$typeId]);
        }
    }

    /**
     * @param list<int>                     $coveredIntermediateTypeIds
     * @param array<int, int>               $stockByTypeId
     * @param array<int, int>               $consumedStockByTypeId
     * @param array<int, OwnedBlueprintUse> $ownedBlueprints         by product typeId
     * @param array<int, string>            $typeNames
     * @return list<IndustryProjectBomLine>
     */
    private function coveredLinesOf(IndustryProject $project, Plan $plan, array $coveredIntermediateTypeIds, array $stockByTypeId, array $consumedStockByTypeId, array $ownedBlueprints, array $typeNames): array
    {
        $firstConsumerByMaterial = $this->firstConsumerByMaterialOf($plan);

        $lines = [];
        foreach ($coveredIntermediateTypeIds as $typeId) {
            $efficiency = $this->projectPlanning->isReaction($typeId)
                ? new BlueprintEfficiency(new MaterialEfficiency(ProductionPlanner::REACTION_EFFICIENCY_LEVEL), new TimeEfficiency(ProductionPlanner::REACTION_EFFICIENCY_LEVEL))
                : (isset($ownedBlueprints[$typeId])
                    ? $ownedBlueprints[$typeId]->efficiency
                    : new BlueprintEfficiency(new MaterialEfficiency(ProductionPlanner::MANUFACTURED_INTERMEDIATE_ME), new TimeEfficiency(ProductionPlanner::MANUFACTURED_INTERMEDIATE_TE)));
            $lines[] = $this->coveredLineOf(
                $typeId,
                $typeNames[$typeId],
                'component',
                $efficiency,
                $consumedStockByTypeId[$typeId],
            )
                ->setParentTypeId($firstConsumerByMaterial[$typeId] ?? throw new \LogicException(\sprintf('Intermediate %d is consumed by no job of the plan.', $typeId)))
                ->setSurplusQuantity(0);
        }

        foreach ($this->coveredTargetGroupsOf($project, $stockByTypeId) as $group) {
            $efficiency = !$this->projectPlanning->isReaction($group->typeId) && isset($ownedBlueprints[$group->typeId])
                ? $ownedBlueprints[$group->typeId]->efficiency
                : $group->efficiency;
            $lines[] = $this->coveredLineOf($group->typeId, $group->typeName, 'final', $efficiency, $consumedStockByTypeId[$group->typeId]);
        }

        return $lines;
    }

    /**
     * @param array<int, int> $stockByTypeId
     * @return list<IdenticalProductGroup>
     */
    private function coveredTargetGroupsOf(IndustryProject $project, array $stockByTypeId): array
    {
        $groups = $this->projectPlanning->targetGroupsOf($project);
        $runsLeft = $this->projectPlanning->runsLeftByGroup($project, $groups, $stockByTypeId);

        if (!$project->isFixedRuns()) {
            return array_values(array_filter($groups, static fn (int $index): bool => 0 === $runsLeft[$index], \ARRAY_FILTER_USE_KEY));
        }

        $coveredByTypeId = [];
        $unfinishedTypeIds = [];
        foreach ($groups as $index => $group) {
            if (0 === $runsLeft[$index]) {
                $coveredByTypeId[$group->typeId] ??= $group;
            } else {
                $unfinishedTypeIds[$group->typeId] = true;
            }
        }

        return array_values(array_diff_key($coveredByTypeId, $unfinishedTypeIds));
    }

    private function coveredLineOf(int $typeId, string $typeName, string $jobGroup, BlueprintEfficiency $efficiency, int $consumedStock): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())
            ->setTypeId($typeId)
            ->setTypeName($typeName)
            ->setRequiredQuantity($consumedStock)
            ->setIsJob(true)
            ->setJobGroup($jobGroup)
            ->setActivityType($this->projectPlanning->isReaction($typeId) ? 'reaction' : 'manufacturing')
            ->setMeLevel($efficiency->materialEfficiency->value)
            ->setTeLevel($efficiency->timeEfficiency->value)
            ->setRuns(0)
            ->setPlannedStructureId(null)
            ->setPlannedStructureStatus(null);
    }

    /**
     * @param list<JobLine>                       $jobLines
     * @param array<int, IndustryActivityProduct> $producers
     * @return array<string, JobLine>
     */
    private function copyLinesOf(array $jobLines, array $producers, User $owner, StructureChoice $copyStructureChoice): array
    {
        $ownedOriginalTypeIds = array_flip($this->originalBlueprintFinder->typeIdsOwnedBy($owner));
        $blueprintTypeIds = array_map(static fn (IndustryActivityProduct $producer): int => $producer->getTypeId(), $producers);
        $copying = IndustryActivityType::Copying->value;
        $copyActivities = $this->activityRepository->findByTypeIdsAndActivityIds(array_values($blueprintTypeIds), [$copying]);

        $jobLinesByProduct = [];
        foreach ($jobLines as $jobLine) {
            $productTypeId = $jobLine['typeId'];
            if (!isset($copyActivities[$blueprintTypeIds[$productTypeId] . '-' . $copying]) || isset($ownedOriginalTypeIds[$blueprintTypeIds[$productTypeId]])) {
                continue;
            }
            $jobLinesByProduct[$productTypeId][] = $jobLine;
        }

        $copyLines = [];
        foreach ($jobLinesByProduct as $productTypeId => $productJobLines) {
            $copies = (new BlueprintCopyPacking())->pack(
                array_map(static fn (array $productJobLine): int => $productJobLine['runs'], $productJobLines),
                $this->blueprintCopyMaxRunsOf($productTypeId, $blueprintTypeIds[$productTypeId]),
            );
            foreach ($copies as $copyIndex => ['runs' => $copyRuns, 'firstIndex' => $firstIndex]) {
                $firstJobLine = $productJobLines[$firstIndex];
                $copyLines[self::copyLineKeyOf($productTypeId, $copyIndex)] = [
                    'typeId' => $productTypeId,
                    'typeName' => $firstJobLine['typeName'],
                    'runs' => $copyRuns,
                    'meLevel' => 0,
                    'teLevel' => 0,
                    'activityType' => 'copy',
                    'jobGroup' => 'blueprint',
                    'parentTypeId' => $firstJobLine['parentTypeId'],
                    'outputPerRun' => $firstJobLine['outputPerRun'],
                    ...$this->plannedStructureOf($copyStructureChoice),
                    'surplusQuantity' => null,
                ];
            }
        }

        return $copyLines;
    }

    private function blueprintCopyMaxRunsOf(int $productTypeId, int $blueprintTypeId): int
    {
        $recipe = $this->blueprintCatalog->recipeFor($productTypeId)
            ?? throw new \UnexpectedValueException(\sprintf('Blueprint %d has no recipe in the SDE: its blueprint copy max runs is unknown.', $blueprintTypeId));

        return $recipe->maxProductionLimit->value;
    }

    private static function copyLineKeyOf(int $productTypeId, int $copyIndex): string
    {
        return \sprintf(self::COPY_LINE_KEY_FORMAT, $productTypeId, $copyIndex);
    }

    private static function t1InventionCopyLineKeyOf(int $t1ProductTypeId, int $copyIndex): string
    {
        return \sprintf('%d:copy:invention:%d', $t1ProductTypeId, $copyIndex);
    }

    /**
     * @param array<int|string, JobLine> $jobAggregation
     */
    private static function dropCopyLinesOf(array &$jobAggregation, int $productTypeId): void
    {
        foreach (array_keys($jobAggregation) as $key) {
            if (1 === preg_match(\sprintf('/^%s$/', \sprintf(self::COPY_LINE_KEY_FORMAT, $productTypeId, self::COPY_LINE_INDEX_PATTERN)), (string) $key)) {
                unset($jobAggregation[$key]);
            }
        }
    }

    /**
     * @return array{plannedStructureId: string|null, plannedStructureStatus: string}
     */
    private function plannedStructureOf(StructureChoice $choice): array
    {
        return [
            'plannedStructureId' => $choice->structure?->id,
            'plannedStructureStatus' => $this->plannedStructureStatusOf($choice->status),
        ];
    }

    private function plannedStructureStatusOf(StructureChoiceStatus $status): string
    {
        return match ($status) {
            StructureChoiceStatus::Assigned => 'assigned',
            StructureChoiceStatus::BestInFavoriteSystem => 'best_in_favorite_system',
            StructureChoiceStatus::BestConfigured => 'best_configured',
            StructureChoiceStatus::BestOutsideFavoriteSystem => 'best_outside_favorite_system',
            StructureChoiceStatus::BestByTotalCost => 'best_by_total_cost',
            StructureChoiceStatus::NotConfigured => 'not_configured',
        };
    }

    private function activityTypeOf(ActivityKind $activity): string
    {
        return match ($activity) {
            ActivityKind::Manufacturing => 'manufacturing',
            ActivityKind::Reaction => 'reaction',
            ActivityKind::Copying, ActivityKind::Invention, ActivityKind::ResearchMaterial, ActivityKind::ResearchTime => throw new \LogicException(\sprintf('A plan has no %s job.', $activity->name)),
        };
    }

    /**
     * @param array<int, array{typeName: string, quantity: int}> $materialAggregation
     * @param array<int|string, JobLine> $jobAggregation
     * @param array<int, int> $declaredRunsByProductTypeId
     * @param array<int, int> $decryptorTypeIdByProductTypeId
     * @param array<int, int> $sourceTypeIdByProductTypeId
     */
    private function replaceT2BlueprintCopiesByInventions(array &$materialAggregation, array &$jobAggregation, StructureChoice $copyStructureChoice, array $declaredRunsByProductTypeId, bool $excludesInvention, array $decryptorTypeIdByProductTypeId, array $sourceTypeIdByProductTypeId, ?Character $inventor): void
    {
        $manufacturingRunsByProduct = [];
        $firstManufacturingJobByProduct = [];
        foreach ($jobAggregation as $job) {
            if ($job['activityType'] !== 'manufacturing') {
                continue;
            }
            if (isset($firstManufacturingJobByProduct[$job['typeId']])) {
                $manufacturingRunsByProduct[$job['typeId']] += $job['runs'];
            } else {
                $firstManufacturingJobByProduct[$job['typeId']] = $job;
                $manufacturingRunsByProduct[$job['typeId']] = $job['runs'];
            }
        }

        $inventionsByProduct = [];
        $inventionTypeIds = [];
        foreach (array_keys($firstManufacturingJobByProduct) as $productTypeId) {
            $invention = $this->inventionCatalog->inventionOf($productTypeId, $sourceTypeIdByProductTypeId[$productTypeId] ?? null);
            if ($invention === null) {
                continue;
            }
            if ($excludesInvention) {
                self::dropCopyLinesOf($jobAggregation, $productTypeId);
                continue;
            }
            $declaredRuns = \array_key_exists($productTypeId, $declaredRunsByProductTypeId) ? $declaredRunsByProductTypeId[$productTypeId] : 0;
            $runsToInvent = $manufacturingRunsByProduct[$productTypeId] - min($declaredRuns, $manufacturingRunsByProduct[$productTypeId]);
            if ($runsToInvent === 0) {
                self::dropCopyLinesOf($jobAggregation, $productTypeId);
                continue;
            }
            if ($invention->baseProbability === null || $invention->baseProbability <= 0) {
                throw new InventionProbabilityMissingException($productTypeId, $invention->t1BlueprintTypeId);
            }
            $t1ProductTypeId = $invention->t1ProductTypeId;
            $decryptor = $this->decryptorChosenFor($productTypeId, $decryptorTypeIdByProductTypeId);
            $skills = $this->inventorSkills->planningOf($inventor, $productTypeId, $sourceTypeIdByProductTypeId[$productTypeId] ?? null)->skills;
            $inventionsByProduct[$productTypeId] = ['recipe' => $invention, 'baseProbability' => $invention->baseProbability, 't1ProductTypeId' => $t1ProductTypeId, 'runsToInvent' => $runsToInvent, 'decryptor' => $decryptor, 'skills' => $skills];
            $inventionTypeIds[] = $t1ProductTypeId ?? $invention->t1BlueprintTypeId;
            if (null !== $decryptor) {
                $inventionTypeIds[] = $decryptor->typeId;
            }
            foreach ($invention->datacores as $datacore) {
                if (!self::isRelicEntry($invention, $datacore)) {
                    $inventionTypeIds[] = $datacore->typeId;
                }
            }
        }

        if ($inventionsByProduct === []) {
            return;
        }

        $typeNames = $this->sdeTypeNames($inventionTypeIds);

        $t1Copies = [];
        foreach ($inventionsByProduct as $productTypeId => ['recipe' => $invention, 'baseProbability' => $baseProbability, 't1ProductTypeId' => $t1ProductTypeId, 'runsToInvent' => $runsToInvent, 'decryptor' => $decryptor, 'skills' => $skills]) {
            $firstManufacturingJob = $firstManufacturingJobByProduct[$productTypeId];
            $attempts = InventionAttempts::needed(new Runs($runsToInvent), $invention->baseRuns->value, $baseProbability, $decryptor, $skills);

            self::dropCopyLinesOf($jobAggregation, $productTypeId);
            $jobAggregation[$productTypeId . ':invention'] = [
                'typeId' => $productTypeId,
                'typeName' => $firstManufacturingJob['typeName'],
                'runs' => $attempts,
                'meLevel' => 0,
                'teLevel' => 0,
                'activityType' => 'invention',
                'jobGroup' => 'blueprint',
                'parentTypeId' => $firstManufacturingJob['parentTypeId'],
                'outputPerRun' => 1,
                ...$this->plannedStructureOf($copyStructureChoice),
                'surplusQuantity' => null,
            ];

            if (null !== $t1ProductTypeId) {
                if (isset($t1Copies[$t1ProductTypeId])) {
                    $t1Copies[$t1ProductTypeId]['attempts'] += $attempts;
                } else {
                    $t1Copies[$t1ProductTypeId] = [
                        'attempts' => $attempts,
                        't1BlueprintTypeId' => $invention->t1BlueprintTypeId,
                        'parentTypeId' => $firstManufacturingJob['parentTypeId'],
                    ];
                }
            }

            $consumed = [];
            foreach (self::relicFirst($invention) as $datacore) {
                $consumed[] = ['typeId' => $datacore->typeId, 'quantity' => $datacore->baseQuantityPerRun->value * $attempts];
            }
            if (null !== $decryptor) {
                $consumed[] = ['typeId' => $decryptor->typeId, 'quantity' => $attempts];
            }
            foreach ($consumed as ['typeId' => $consumedTypeId, 'quantity' => $quantity]) {
                if (isset($materialAggregation[$consumedTypeId])) {
                    $materialAggregation[$consumedTypeId]['quantity'] += $quantity;
                } else {
                    $materialAggregation[$consumedTypeId] = [
                        'typeName' => $typeNames[$consumedTypeId],
                        'quantity' => $quantity,
                    ];
                }
            }
        }

        foreach ($t1Copies as $t1ProductTypeId => ['attempts' => $attempts, 't1BlueprintTypeId' => $t1BlueprintTypeId, 'parentTypeId' => $parentTypeId]) {
            $copyRuns = Runs::splitUnderCap(new Runs($attempts), new Runs($this->blueprintCopyMaxRunsOf($t1ProductTypeId, $t1BlueprintTypeId)));
            foreach ($copyRuns as $copyIndex => $copyRunsOfLine) {
                $jobAggregation[self::t1InventionCopyLineKeyOf($t1ProductTypeId, $copyIndex)] = [
                    'typeId' => $t1ProductTypeId,
                    'typeName' => $typeNames[$t1ProductTypeId],
                    'runs' => $copyRunsOfLine->value,
                    'meLevel' => 0,
                    'teLevel' => 0,
                    'activityType' => 'copy',
                    'jobGroup' => 'blueprint',
                    'parentTypeId' => $parentTypeId,
                    'outputPerRun' => 1,
                    ...$this->plannedStructureOf($copyStructureChoice),
                    'surplusQuantity' => null,
                ];
            }
        }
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
     * @param list<int> $typeIds
     * @return array<int, string>
     */
    private function sdeTypeNames(array $typeIds): array
    {
        $typeNames = [];
        foreach ($this->entityManager->getRepository(InvType::class)->findBy(['typeId' => $typeIds]) as $type) {
            $typeNames[$type->getTypeId()] = $type->getTypeName();
        }

        $missingTypeIds = array_values(array_diff($typeIds, array_keys($typeNames)));
        if ($missingTypeIds !== []) {
            throw new TypeMissingFromSdeException($missingTypeIds);
        }

        return $typeNames;
    }

    private static function isRelicEntry(InventionRecipe $invention, RecipeMaterial $datacore): bool
    {
        return null === $invention->t1ProductTypeId && $datacore->typeId === $invention->t1BlueprintTypeId;
    }

    /**
     * @return list<RecipeMaterial>
     */
    private static function relicFirst(InventionRecipe $invention): array
    {
        $relics = array_values(array_filter($invention->datacores, static fn (RecipeMaterial $datacore): bool => self::isRelicEntry($invention, $datacore)));
        $others = array_values(array_filter($invention->datacores, static fn (RecipeMaterial $datacore): bool => !self::isRelicEntry($invention, $datacore)));

        return [...$relics, ...$others];
    }
}
