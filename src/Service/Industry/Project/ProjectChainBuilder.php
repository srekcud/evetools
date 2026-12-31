<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryProjectSale;
use App\Enum\BomLineMarkState;
use App\Enum\ContributionStatus;
use App\Industry\Application\PlannedCopyDurations;
use App\Industry\Application\StructureChoiceStatus;
use App\Industry\Domain\MissingData;
use App\Industry\Domain\Runs;

final readonly class ProjectChainBuilder
{
    private const string ACTIVITY_COPY = 'copy';

    private const string STAGE_BLUEPRINT = 'blueprint';
    private const string STAGE_MATERIAL = 'material';
    private const string STAGE_COMPONENT = 'component';
    private const string STAGE_PRODUCT = 'product';
    private const string STAGE_SALE = 'sale';

    private const array STAGE_ORDER = [
        self::STAGE_BLUEPRINT => 0,
        self::STAGE_MATERIAL => 1,
        self::STAGE_COMPONENT => 2,
        self::STAGE_PRODUCT => 3,
    ];

    private const string STATUS_TODO = 'todo';
    private const string STATUS_ACTIVE = 'active';
    private const string STATUS_DONE = 'done';
    private const string STATUS_BLOCKED = 'blocked';
    private const string STATUS_UNKNOWN = 'unknown';
    private const string STATUS_MISSING_MATERIALS = 'missing_materials';

    private const array COMPONENT_STATUS_ORDER = [
        self::STATUS_TODO => 0,
        self::STATUS_MISSING_MATERIALS => 1,
        self::STATUS_UNKNOWN => 2,
        self::STATUS_ACTIVE => 3,
        self::STATUS_BLOCKED => 4,
        self::STATUS_DONE => 5,
    ];

    private const array LAUNCHABLE_STATUSES = [self::STATUS_TODO, self::STATUS_ACTIVE];

    private const array MATERIAL_STATUS_ORDER = [
        self::STATUS_TODO => 0,
        self::STATUS_ACTIVE => 1,
        self::STATUS_DONE => 2,
    ];

    private const string COST_NONE = 'none';
    private const string COST_UNKNOWN = 'unknown';
    private const string COST_KNOWN = 'known';

    private const string SALE_NODE_ID = 'sale';

    private const string PLANNED_STRUCTURE_NOT_CONFIGURED = 'not_configured';
    private const array PLANNED_STRUCTURE_STATUSES = [
        'assigned',
        'best_in_favorite_system',
        'best_configured',
        'best_outside_favorite_system',
        'best_by_total_cost',
        self::PLANNED_STRUCTURE_NOT_CONFIGURED,
    ];

    private const array PLANNED_STRUCTURE_STATUS_CASES = [
        'assigned' => StructureChoiceStatus::Assigned,
        'best_in_favorite_system' => StructureChoiceStatus::BestInFavoriteSystem,
        'best_configured' => StructureChoiceStatus::BestConfigured,
        'best_outside_favorite_system' => StructureChoiceStatus::BestOutsideFavoriteSystem,
        'best_by_total_cost' => StructureChoiceStatus::BestByTotalCost,
        self::PLANNED_STRUCTURE_NOT_CONFIGURED => StructureChoiceStatus::NotConfigured,
    ];

    private const array LINK_STATUSES_IN_PROGRESS = [
        CachedIndustryJob::STATUS_ACTIVE,
        CachedIndustryJob::STATUS_PAUSED,
        CachedIndustryJob::STATUS_READY,
    ];

    public function __construct(private PlannedCopyDurations $plannedCopyDurations, private ChainRecipeIngredients $recipeIngredients)
    {
    }

    /**
     * @param array<IndustryProjectBomLine>      $bomLines
     * @param array<IndustryProjectContribution> $contributions
     * @param array<IndustryProjectSale>         $sales
     * @param array<string, string>              $structureNamesById
     * @param array<string, array<int, int>>|null $jobMaterialNeeds null when the plan of the owner could not be computed
     */
    public function build(IndustryProject $project, array $bomLines, array $contributions, array $sales, array $structureNamesById, ?array $jobMaterialNeeds, ProjectLineFulfillments $fulfillments): ProjectChain
    {
        $contributionsByLineId = $this->approvedContributionsByLineId($contributions);
        $chargedValues = new ChargedContributionValues(array_merge(...array_values($contributionsByLineId)), $project->getSurplusStoredAt() !== null);
        [$orderedLines, $parentIdByLineId, $componentsByParentId, $levelByTypeId] = $this->dependenciesOf($bomLines);
        $supply = ChainMaterialSupply::allocate($bomLines, $levelByTypeId, $jobMaterialNeeds, $fulfillments);

        $owner = $project->getOwner();
        $ownerId = $owner->getId() ?? throw new \LogicException('The owner of a project has no id.');
        $ownerCharacterNames = [];
        foreach ($owner->getCharacters() as $character) {
            $ownerCharacterNames[$character->getEveCharacterId()] = $character->getName();
        }

        $jobStatusByLineId = [];
        $nodes = [];
        foreach ($orderedLines as $line) {
            $nodes[] = $this->nodeOf(
                $line,
                $parentIdByLineId[self::lineId($line)],
                $contributionsByLineId[self::lineId($line)] ?? [],
                $chargedValues,
                $structureNamesById,
                $componentsByParentId,
                $jobStatusByLineId,
                $levelByTypeId,
                $supply,
                $fulfillments,
                self::ACTIVITY_COPY === $line->getActivityType() ? $this->plannedCopyDurationOf($line, $ownerId->toRfc4122(), $ownerCharacterNames) : null,
            );
        }
        usort($nodes, fn (ProjectChainNode $left, ProjectChainNode $right): int => self::STAGE_ORDER[$left->stage] <=> self::STAGE_ORDER[$right->stage]
            ?: $this->compareWithinStage($left, $right));
        $nodes[] = $this->saleNode($project, $sales);

        return new ProjectChain($nodes);
    }

    /**
     * @param array<IndustryProjectBomLine>                $bomLines
     * @param \Closure(): (array<string, array<int, int>>|null) $loadJobMaterialNeeds only called when a job status depends on the material supply
     * @return list<string>
     */
    public function launchableJobLineIdsOf(array $bomLines, \Closure $loadJobMaterialNeeds, ProjectLineFulfillments $fulfillments): array
    {
        [$orderedLines, , $componentsByParentId, $levelByTypeId] = $this->dependenciesOf($bomLines);
        $statusOf = $this->lazyJobStatusReader($orderedLines, $componentsByParentId, self::supplyLoadedOnce($bomLines, $levelByTypeId, $loadJobMaterialNeeds, $fulfillments), $fulfillments);

        $launchableLineIds = [];
        foreach ($orderedLines as $line) {
            if ($line->isJob() && null === $line->getRuns()) {
                $launchableLineIds[] = self::lineId($line);
            }
        }
        foreach ($orderedLines as $line) {
            if ($line->isJob() && null !== $line->getRuns() && \in_array($statusOf($line), self::LAUNCHABLE_STATUSES, true)) {
                $launchableLineIds[] = self::lineId($line);
            }
        }

        return $launchableLineIds;
    }

    /**
     * @param array<IndustryProjectBomLine>                $bomLines
     * @param \Closure(): (array<string, array<int, int>>|null) $loadJobMaterialNeeds only called when a job status depends on the material supply
     * @param \Closure(IndustryProjectBomLine): bool       $isWanted asked before the status of a line is computed
     * @return \Generator<int, IndustryProjectBomLine> in the order of the chain
     */
    public function todoJobLinesOf(array $bomLines, \Closure $loadJobMaterialNeeds, ProjectLineFulfillments $fulfillments, \Closure $isWanted): \Generator
    {
        [$orderedLines, , $componentsByParentId, $levelByTypeId] = $this->dependenciesOf($bomLines);
        $statusOf = $this->lazyJobStatusReader($orderedLines, $componentsByParentId, self::supplyLoadedOnce($bomLines, $levelByTypeId, $loadJobMaterialNeeds, $fulfillments), $fulfillments);

        $jobLines = array_values(array_filter($orderedLines, static fn (IndustryProjectBomLine $line): bool => $line->isJob() && null !== $line->getRuns()));
        usort($jobLines, fn (IndustryProjectBomLine $left, IndustryProjectBomLine $right): int => self::STAGE_ORDER[$this->stageOf($left)] <=> self::STAGE_ORDER[$this->stageOf($right)]
            ?: (self::STAGE_COMPONENT === $this->stageOf($left) ? $levelByTypeId[$left->getTypeId()] <=> $levelByTypeId[$right->getTypeId()] : 0));

        foreach ($jobLines as $line) {
            if ($isWanted($line) && self::STATUS_TODO === $statusOf($line)) {
                yield $line;
            }
        }
    }

    /**
     * @param array<IndustryProjectBomLine>                $bomLines
     * @param array<int, int>                              $levelByTypeId
     * @param \Closure(): (array<string, array<int, int>>|null) $loadJobMaterialNeeds
     * @return \Closure(): ChainMaterialSupply
     */
    private static function supplyLoadedOnce(array $bomLines, array $levelByTypeId, \Closure $loadJobMaterialNeeds, ProjectLineFulfillments $fulfillments): \Closure
    {
        $supply = null;

        return static function () use (&$supply, $bomLines, $levelByTypeId, $loadJobMaterialNeeds, $fulfillments): ChainMaterialSupply {
            return $supply ??= ChainMaterialSupply::allocate($bomLines, $levelByTypeId, $loadJobMaterialNeeds(), $fulfillments);
        };
    }

    /**
     * @param list<IndustryProjectBomLine>                $orderedLines
     * @param array<string, list<IndustryProjectBomLine>> $componentsByParentId
     * @param \Closure(): ChainMaterialSupply             $supplyOf
     * @return \Closure(IndustryProjectBomLine): string
     */
    private function lazyJobStatusReader(array $orderedLines, array $componentsByParentId, \Closure $supplyOf, ProjectLineFulfillments $fulfillments): \Closure
    {
        $jobStatusByLineId = [];
        foreach ($orderedLines as $line) {
            if ($line->isJob() && null === $line->getRuns()) {
                $jobStatusByLineId[self::lineId($line)] = self::STATUS_UNKNOWN;
            }
        }

        return function (IndustryProjectBomLine $line) use (&$jobStatusByLineId, $componentsByParentId, $supplyOf, $fulfillments): string {
            return $this->jobStatusOf($line, $componentsByParentId, $jobStatusByLineId, $supplyOf, $fulfillments);
        };
    }

    /**
     * @param array<IndustryProjectBomLine> $bomLines
     * @return array{list<IndustryProjectBomLine>, array<string, string|null>, array<string, list<IndustryProjectBomLine>>, array<int, int>}
     */
    private function dependenciesOf(array $bomLines): array
    {
        $orderedLines = $this->orderedLines($bomLines);
        $jobNodeIdByTypeId = $this->jobNodeIdByTypeId($orderedLines);

        $parentIdByLineId = [];
        $componentsByParentId = [];
        foreach ($orderedLines as $line) {
            $parentId = $this->parentIdOf($line, $jobNodeIdByTypeId);
            $parentIdByLineId[self::lineId($line)] = $parentId;
            if (null !== $parentId && self::STAGE_COMPONENT === $this->stageOf($line)) {
                $componentsByParentId[$parentId][] = $line;
            }
        }

        $producedIngredientsByTypeId = $this->recipeIngredients->producedIngredientsOf(ChainManufacturingLevels::jobTypeIdsOf($bomLines));
        $levelByTypeId = ChainManufacturingLevels::byTypeId($bomLines, $producedIngredientsByTypeId);

        return [
            $orderedLines,
            $parentIdByLineId,
            $this->withProducersOfRecipeInputs($componentsByParentId, $orderedLines, $producedIngredientsByTypeId),
            $levelByTypeId,
        ];
    }

    /**
     * @param array<IndustryProjectBomLine> $bomLines
     * @return list<IndustryProjectBomLine>
     */
    private function orderedLines(array $bomLines): array
    {
        usort($bomLines, fn (IndustryProjectBomLine $left, IndustryProjectBomLine $right): int => self::STAGE_ORDER[$this->stageOf($left)] <=> self::STAGE_ORDER[$this->stageOf($right)]
            ?: $left->getTypeName() <=> $right->getTypeName()
            ?: self::lineId($left) <=> self::lineId($right));

        return $bomLines;
    }

    private function compareWithinStage(ProjectChainNode $left, ProjectChainNode $right): int
    {
        $byNameThenId = ($left->typeName <=> $right->typeName) ?: ($left->id <=> $right->id);

        return match ($left->stage) {
            self::STAGE_COMPONENT => (self::COMPONENT_STATUS_ORDER[$left->status] <=> self::COMPONENT_STATUS_ORDER[$right->status])
                ?: ($left->level <=> $right->level)
                ?: $byNameThenId,
            self::STAGE_MATERIAL => (self::MATERIAL_STATUS_ORDER[$left->status] <=> self::MATERIAL_STATUS_ORDER[$right->status])
                ?: (($left->level ?? \PHP_INT_MAX) <=> ($right->level ?? \PHP_INT_MAX))
                ?: (self::remainingShareOf($right) <=> self::remainingShareOf($left))
                ?: $byNameThenId,
            default => $byNameThenId,
        };
    }

    private static function remainingShareOf(ProjectChainNode $material): float
    {
        if (null === $material->requiredQuantity || null === $material->fulfilledQuantity) {
            throw new \UnexpectedValueException(\sprintf('Material node %s has no quantities.', $material->id));
        }

        return 0 === $material->requiredQuantity ? 0.0 : ($material->requiredQuantity - $material->fulfilledQuantity) / $material->requiredQuantity;
    }

    private function stageOf(IndustryProjectBomLine $line): string
    {
        if (!$line->isJob()) {
            return self::STAGE_MATERIAL;
        }

        return match ($line->getJobGroup()) {
            'blueprint' => self::STAGE_BLUEPRINT,
            'component' => self::STAGE_COMPONENT,
            'final' => self::STAGE_PRODUCT,
            default => throw new \UnexpectedValueException(\sprintf('BOM line %s has the unknown job group "%s".', self::lineId($line), $line->getJobGroup() ?? 'null')),
        };
    }

    /**
     * @param array<string, list<IndustryProjectBomLine>> $componentsByParentId
     * @param list<IndustryProjectBomLine>                $orderedLines
     * @param array<int, list<int>>                       $producedIngredientsByTypeId
     * @return array<string, list<IndustryProjectBomLine>>
     */
    private function withProducersOfRecipeInputs(array $componentsByParentId, array $orderedLines, array $producedIngredientsByTypeId): array
    {
        $componentLinesByTypeId = [];
        foreach ($orderedLines as $line) {
            if (self::STAGE_COMPONENT === $this->stageOf($line)) {
                $componentLinesByTypeId[$line->getTypeId()][] = $line;
            }
        }

        foreach ($orderedLines as $consumer) {
            if (!\in_array($this->stageOf($consumer), [self::STAGE_COMPONENT, self::STAGE_PRODUCT], true)) {
                continue;
            }
            $consumerId = self::lineId($consumer);
            $ingredientTypeIds = $producedIngredientsByTypeId[$consumer->getTypeId()]
                ?? throw new \UnexpectedValueException(\sprintf('The recipe of type %d is unknown.', $consumer->getTypeId()));
            foreach ($ingredientTypeIds as $ingredientTypeId) {
                foreach ($componentLinesByTypeId[$ingredientTypeId] ?? [] as $producer) {
                    if (!\in_array($producer, $componentsByParentId[$consumerId] ?? [], true)) {
                        $componentsByParentId[$consumerId][] = $producer;
                    }
                }
            }
        }

        return $componentsByParentId;
    }

    /**
     * @param list<IndustryProjectBomLine> $orderedLines
     * @return array<int, string>
     */
    private function jobNodeIdByTypeId(array $orderedLines): array
    {
        $jobNodeIdByTypeId = [];
        foreach ($orderedLines as $line) {
            if (\in_array($this->stageOf($line), [self::STAGE_COMPONENT, self::STAGE_PRODUCT], true)) {
                $jobNodeIdByTypeId[$line->getTypeId()] ??= self::lineId($line);
            }
        }

        return $jobNodeIdByTypeId;
    }

    /**
     * @param array<int, string> $jobNodeIdByTypeId
     */
    private function parentIdOf(IndustryProjectBomLine $line, array $jobNodeIdByTypeId): ?string
    {
        $consumerTypeId = $line->getParentTypeId();
        $consumerNodeId = null === $consumerTypeId ? null : $jobNodeIdByTypeId[$consumerTypeId] ?? null;
        $stage = $this->stageOf($line);

        if (self::STAGE_COMPONENT === $stage) {
            return $consumerNodeId;
        }
        if (self::STAGE_BLUEPRINT === $stage) {
            return $jobNodeIdByTypeId[$line->getTypeId()] ?? $consumerNodeId;
        }

        return null;
    }

    /**
     * @param array<IndustryProjectContribution> $contributions
     * @return array<string, list<IndustryProjectContribution>>
     */
    private function approvedContributionsByLineId(array $contributions): array
    {
        $contributionsByLineId = [];
        foreach ($contributions as $contribution) {
            $line = $contribution->getBomItem();
            if (null === $line || ContributionStatus::Approved !== $contribution->getStatus()) {
                continue;
            }
            $contributionsByLineId[self::lineId($line)][] = $contribution;
        }

        return $contributionsByLineId;
    }

    /**
     * @param list<IndustryProjectContribution>             $approvedContributions
     * @param array<string, string>                         $structureNamesById
     * @param array<string, list<IndustryProjectBomLine>>   $componentsByParentId
     * @param array<string, string>                         $jobStatusByLineId
     * @param array<int, int>                               $levelByTypeId
     * @param array{seconds: int|null, missingData: list<array{reason: string, typeId: int|null}>, characterName: string|null}|null $plannedCopyDuration
     */
    private function nodeOf(
        IndustryProjectBomLine $line,
        ?string $parentId,
        array $approvedContributions,
        ChargedContributionValues $chargedValues,
        array $structureNamesById,
        array $componentsByParentId,
        array &$jobStatusByLineId,
        array $levelByTypeId,
        ChainMaterialSupply $supply,
        ProjectLineFulfillments $fulfillments,
        ?array $plannedCopyDuration,
    ): ProjectChainNode {
        $stage = $this->stageOf($line);
        [$costState, $realCost] = $this->costOf($approvedContributions, $chargedValues);
        $isJob = $line->isJob();
        $jobs = $isJob ? $this->jobsOf($line) : [];

        return new ProjectChainNode(
            self::lineId($line),
            $stage,
            $parentId,
            $line->getTypeId(),
            $line->getTypeName(),
            $line->getActivityType(),
            $isJob ? $line->getRuns() : null,
            $isJob ? $line->getMeLevel() : null,
            $isJob ? $line->getTeLevel() : null,
            $line->getRequiredQuantity(),
            $isJob ? $line->getFulfilledQuantity() : $fulfillments->fulfilledOf($line),
            $isJob ? $this->jobStatusOf($line, $componentsByParentId, $jobStatusByLineId, static fn (): ChainMaterialSupply => $supply, $fulfillments) : $this->materialStatusOf($line, $fulfillments),
            $costState,
            $realCost,
            $this->suppliersOf($approvedContributions),
            $jobs,
            $this->structuresOf($jobs),
            \in_array($stage, [self::STAGE_COMPONENT, self::STAGE_PRODUCT], true) || null !== $plannedCopyDuration || IndustryProjectBomLine::ACTIVITY_INVENTION === $line->getActivityType() ? $this->plannedStructureOf($line, $structureNamesById) : null,
            null,
            null,
            match ($stage) {
                self::STAGE_COMPONENT, self::STAGE_PRODUCT => $levelByTypeId[$line->getTypeId()] ?? throw new \UnexpectedValueException(\sprintf('Job line %s has no manufacturing level.', self::lineId($line))),
                self::STAGE_MATERIAL => $supply->firstConsumerLevel($line->getTypeId()),
                self::STAGE_BLUEPRINT => $levelByTypeId[$line->getTypeId()] ?? null,
                default => null,
            },
            $plannedCopyDuration,
            $isJob ? $this->markOf($line) : null,
        );
    }

    /**
     * @return array{state: string, runs: int}|null
     */
    private function markOf(IndustryProjectBomLine $line): ?array
    {
        $mark = $line->getMark();
        if (null === $mark) {
            return null;
        }

        return [
            'state' => $mark->getState()->value,
            'runs' => min($mark->getRuns(), $line->getRuns() ?? throw new \UnexpectedValueException(\sprintf('Job line %s has no runs.', self::lineId($line)))),
        ];
    }

    /**
     * @param array<int, string> $ownerCharacterNames
     * @return array{seconds: int|null, missingData: list<array{reason: string, typeId: int|null}>, characterName: string|null}
     */
    private function plannedCopyDurationOf(IndustryProjectBomLine $line, string $ownerId, array $ownerCharacterNames): array
    {
        $status = $line->getPlannedStructureStatus();
        $duration = $this->plannedCopyDurations->of(
            $ownerId,
            $ownerCharacterNames,
            $line->getTypeId(),
            new Runs($line->getRuns() ?? throw new \UnexpectedValueException(\sprintf('Copy line %s has no runs.', self::lineId($line)))),
            $line->getPlannedStructureId(),
            null === $status ? null : self::PLANNED_STRUCTURE_STATUS_CASES[$status] ?? throw new \UnexpectedValueException(\sprintf('BOM line %s has the unknown planned structure status "%s".', self::lineId($line), $status)),
        );

        return [
            'seconds' => $duration->seconds,
            'missingData' => array_map(static fn (MissingData $missingData): array => ['reason' => $missingData->reason, 'typeId' => $missingData->typeId], $duration->missingData),
            'characterName' => $duration->characterName,
        ];
    }

    private function materialStatusOf(IndustryProjectBomLine $line, ProjectLineFulfillments $fulfillments): string
    {
        $fulfilledQuantity = $fulfillments->fulfilledOf($line);

        return match (true) {
            $fulfilledQuantity >= $line->getRequiredQuantity() => self::STATUS_DONE,
            $fulfilledQuantity > 0 => self::STATUS_ACTIVE,
            default => self::STATUS_TODO,
        };
    }

    /**
     * @param array<string, list<IndustryProjectBomLine>> $componentsByParentId
     * @param array<string, string>                       $jobStatusByLineId
     * @param \Closure(): ChainMaterialSupply             $supplyOf
     */
    private function jobStatusOf(IndustryProjectBomLine $line, array $componentsByParentId, array &$jobStatusByLineId, \Closure $supplyOf, ProjectLineFulfillments $fulfillments): string
    {
        $lineId = self::lineId($line);
        if (isset($jobStatusByLineId[$lineId])) {
            return $jobStatusByLineId[$lineId];
        }

        return $jobStatusByLineId[$lineId] = $this->computedJobStatusOf($line, $componentsByParentId, $jobStatusByLineId, $supplyOf, $fulfillments);
    }

    /**
     * @param array<string, list<IndustryProjectBomLine>> $componentsByParentId
     * @param array<string, string>                       $jobStatusByLineId
     * @param \Closure(): ChainMaterialSupply             $supplyOf
     */
    private function computedJobStatusOf(IndustryProjectBomLine $line, array $componentsByParentId, array &$jobStatusByLineId, \Closure $supplyOf, ProjectLineFulfillments $fulfillments): string
    {
        $deliveredRuns = 0;
        $hasJobInProgress = false;
        foreach ($line->getJobMatches() as $link) {
            $linkStatus = $link->getStatus();
            if (CachedIndustryJob::STATUS_DELIVERED === $linkStatus) {
                $deliveredRuns += $link->getRuns();
            } elseif (\in_array($linkStatus, self::LINK_STATUSES_IN_PROGRESS, true)) {
                $hasJobInProgress = true;
            } elseif (!\in_array($linkStatus, CachedIndustryJob::STATUSES_WITHOUT_OUTPUT, true)) {
                return self::STATUS_UNKNOWN;
            }
        }

        $runs = $line->getRuns() ?? throw new \UnexpectedValueException(\sprintf('Job line %s has no runs.', self::lineId($line)));
        $mark = $line->getMark();
        if (null !== $mark) {
            if (BomLineMarkState::Done === $mark->getState()) {
                $deliveredRuns = max($deliveredRuns, min($mark->getRuns(), $runs));
            } else {
                $hasJobInProgress = true;
            }
        }

        if ($deliveredRuns >= $runs || (!$hasJobInProgress && 0 === $fulfillments->runsOf($line))) {
            return self::STATUS_DONE;
        }
        if ($hasJobInProgress || $deliveredRuns > 0) {
            return self::STATUS_ACTIVE;
        }

        foreach ($componentsByParentId[self::lineId($line)] ?? [] as $component) {
            if (self::STATUS_DONE !== $this->jobStatusOf($component, $componentsByParentId, $jobStatusByLineId, $supplyOf, $fulfillments)) {
                return self::STATUS_BLOCKED;
            }
        }

        if (!\in_array($this->stageOf($line), [self::STAGE_COMPONENT, self::STAGE_PRODUCT], true)) {
            return self::STATUS_TODO;
        }

        return match ($supplyOf()->isSupplied(self::lineId($line))) {
            true => self::STATUS_TODO,
            false => self::STATUS_MISSING_MATERIALS,
            null => self::STATUS_UNKNOWN,
        };
    }

    /**
     * @param list<IndustryProjectContribution> $approvedContributions
     * @return array{string, float|null}
     */
    private function costOf(array $approvedContributions, ChargedContributionValues $chargedValues): array
    {
        if ([] === $approvedContributions) {
            return [self::COST_NONE, null];
        }

        $realCost = 0.0;
        foreach ($approvedContributions as $contribution) {
            $value = $chargedValues->of($contribution);
            if (null === $value) {
                return [self::COST_UNKNOWN, null];
            }
            $realCost += $value;
        }

        return [self::COST_KNOWN, $realCost];
    }

    /**
     * @param list<IndustryProjectContribution> $approvedContributions
     * @return list<array{participantId: string, characterName: string|null, type: string, quantity: int}>
     */
    private function suppliersOf(array $approvedContributions): array
    {
        $suppliers = [];
        foreach ($approvedContributions as $contribution) {
            $member = $contribution->getMember();
            $participantId = $member->getId()->toRfc4122();
            $type = $contribution->getType()->value;
            $key = $participantId.':'.$type;
            $suppliers[$key] ??= ['participantId' => $participantId, 'characterName' => PilotName::of($member->getUser()), 'type' => $type, 'quantity' => 0];
            $suppliers[$key]['quantity'] += $contribution->getQuantity();
        }

        return array_values($suppliers);
    }

    /**
     * @return list<array{esiJobId: int, status: string, runs: int, characterName: string|null, endDate: string|null, cost: float|null, facilityName: string|null}>
     */
    private function jobsOf(IndustryProjectBomLine $line): array
    {
        $jobs = [];
        foreach ($line->getJobMatches() as $link) {
            if (\in_array($link->getStatus(), CachedIndustryJob::STATUSES_WITHOUT_OUTPUT, true)) {
                continue;
            }
            $jobs[] = $this->jobOf($link);
        }

        return $jobs;
    }

    /**
     * @return array{esiJobId: int, status: string, runs: int, characterName: string|null, endDate: string|null, cost: float|null, facilityName: string|null}
     */
    private function jobOf(IndustryProjectJobMatch $link): array
    {
        return [
            'esiJobId' => $link->getEsiJobId(),
            'status' => $link->getStatus(),
            'runs' => $link->getRuns(),
            'characterName' => $link->getCharacterName(),
            'endDate' => $link->getEndDate()?->format(\DATE_ATOM),
            'cost' => $link->getCost(),
            'facilityName' => $link->getFacilityName(),
        ];
    }

    /**
     * @param list<array{facilityName: string|null}> $jobs
     * @return list<string>
     */
    private function structuresOf(array $jobs): array
    {
        $facilityNames = [];
        foreach ($jobs as $job) {
            if (null !== $job['facilityName']) {
                $facilityNames[$job['facilityName']] = $job['facilityName'];
            }
        }

        return array_values($facilityNames);
    }

    /**
     * @param array<string, string> $structureNamesById
     * @return array{name: string|null, status: string}|null
     */
    private function plannedStructureOf(IndustryProjectBomLine $line, array $structureNamesById): ?array
    {
        $status = $line->getPlannedStructureStatus();
        if (null === $status) {
            return null;
        }
        if (!\in_array($status, self::PLANNED_STRUCTURE_STATUSES, true)) {
            throw new \UnexpectedValueException(\sprintf('BOM line %s has the unknown planned structure status "%s".', self::lineId($line), $status));
        }

        $structureId = $line->getPlannedStructureId();
        if (null === $structureId || self::PLANNED_STRUCTURE_NOT_CONFIGURED === $status) {
            return null;
        }

        return ['name' => $structureNamesById[$structureId] ?? null, 'status' => $status];
    }

    /**
     * @param array<IndustryProjectSale> $sales
     */
    private function saleNode(IndustryProject $project, array $sales): ProjectChainNode
    {
        $soldQuantity = 0;
        $grossRevenue = 0.0;
        foreach ($sales as $sale) {
            $soldQuantity += $sale->getQuantity();
            $grossRevenue += $sale->getTotalPrice();
        }

        return new ProjectChainNode(
            self::SALE_NODE_ID,
            self::STAGE_SALE,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            match (true) {
                $project->isCompleted() => self::STATUS_DONE,
                [] !== $sales => self::STATUS_ACTIVE,
                default => self::STATUS_TODO,
            },
            self::COST_NONE,
            null,
            [],
            [],
            [],
            null,
            $soldQuantity,
            $grossRevenue,
            null,
        );
    }

    private static function lineId(IndustryProjectBomLine $line): string
    {
        return $line->getId()->toRfc4122();
    }
}
