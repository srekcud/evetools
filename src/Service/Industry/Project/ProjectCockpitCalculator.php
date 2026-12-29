<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Enum\ProjectStatus;

final readonly class ProjectCockpitCalculator
{
    private const string PHASE_PREPARE = 'prepare';
    private const string PHASE_SUPPLY = 'supply';
    private const string PHASE_PRODUCE = 'produce';
    private const string PHASE_SELL = 'sell';
    private const string PHASE_CLOSE = 'close';
    private const array PHASE_KEYS = [
        self::PHASE_PREPARE,
        self::PHASE_SUPPLY,
        self::PHASE_PRODUCE,
        self::PHASE_SELL,
        self::PHASE_CLOSE,
    ];
    private const array PERSONAL_USE_PHASE_KEYS = [
        self::PHASE_PREPARE,
        self::PHASE_SUPPLY,
        self::PHASE_PRODUCE,
        self::PHASE_CLOSE,
    ];

    private const string STATE_DONE = 'done';
    private const string STATE_CURRENT = 'current';
    private const string STATE_BLOCKED = 'blocked';
    private const string STATE_UPCOMING = 'upcoming';

    private const string BLOCKED_MATERIALS_MISSING = 'materials_missing';
    private const string BLOCKED_JOBS_UNFINISHED = 'jobs_unfinished';

    private const string ACTION_SETTLE_TRANSFERS = 'settle_transfers';
    private const string ACTION_COPY_RECAP = 'copy_recap';
    private const string ACTION_REVIEW_JOIN_REQUESTS = 'review_join_requests';
    private const string ACTION_REVIEW_CONTRIBUTIONS = 'review_contributions';
    private const string ACTION_START_PROJECT = 'start_project';
    private const string ACTION_SOURCE_MATERIAL = 'source_material';
    private const string ACTION_DELIVER_PURCHASES = 'deliver_purchases';
    private const string ACTION_LAUNCH_JOB = 'launch_job';
    private const string ACTION_AWAIT_JOBS = 'await_jobs';
    private const string ACTION_START_SELLING = 'start_selling';
    private const string ACTION_RECORD_SALE = 'record_sale';
    private const string ACTION_COMPLETE_PROJECT = 'complete_project';
    private const string ACTION_NOTHING_TO_DO = 'nothing_to_do';

    private const string TAB_MATERIALS = 'materials';
    private const string TAB_CONTRIBUTIONS = 'contributions';
    private const string TAB_MEMBERS = 'members';
    private const string TAB_SALES = 'sales';
    private const string TAB_FINANCES = 'finances';

    private const string JOB_GROUP_FINAL = 'final';
    private const array JOB_GROUP_RANK = [
        'blueprint' => 0,
        'component' => 1,
        self::JOB_GROUP_FINAL => 2,
    ];

    private const int SINGLE_STEP = 1;
    private const int NONE = 0;

    public function calculate(ProjectCockpitInput $input): ProjectCockpit
    {
        $materialLines = array_values(array_filter($input->bomLines, static fn (CockpitBomLine $line): bool => !$line->isJob));
        $jobLines = array_values(array_filter($input->bomLines, static fn (CockpitBomLine $line): bool => $line->isJob));
        $finalLines = array_values(array_filter($jobLines, static fn (CockpitBomLine $line): bool => $line->jobGroup === self::JOB_GROUP_FINAL));
        $uncoveredMaterials = $this->undelivered($materialLines);
        $undeliveredJobs = $this->undeliveredJobs($jobLines);
        $unitsToSell = array_sum(array_map(static fn (CockpitBomLine $line): int => $line->requiredQuantity, $finalLines));
        $unitsSold = min($unitsToSell, $this->soldUnitsOf($finalLines, $input->soldQuantityByTypeId));
        $phaseKeys = $input->personalUse ? self::PERSONAL_USE_PHASE_KEYS : self::PHASE_KEYS;

        $counters = [
            self::PHASE_PREPARE => [$input->status === ProjectStatus::Draft ? self::NONE : self::SINGLE_STEP, self::SINGLE_STEP],
            self::PHASE_SUPPLY => [\count($materialLines) - \count($uncoveredMaterials), \count($materialLines)],
            self::PHASE_PRODUCE => [\count($jobLines) - \count($undeliveredJobs), \count($jobLines)],
            self::PHASE_SELL => [$unitsSold, $unitsToSell],
            self::PHASE_CLOSE => [$input->status === ProjectStatus::Completed ? self::SINGLE_STEP : self::NONE, self::SINGLE_STEP],
        ];
        $productionStarted = $this->productionStarted($jobLines);
        $purchasesToDeliverCount = $input->purchasesToDeliverCount;
        $isSourcingPhase = $input->status === ProjectStatus::InProgress && ($uncoveredMaterials !== [] || $purchasesToDeliverCount > self::NONE) && !$productionStarted;
        $blockedReasons = $this->blockedReasons($input->status, \count($uncoveredMaterials), \count($undeliveredJobs), $isSourcingPhase);
        $unitsLeftToSell = $input->personalUse ? self::NONE : $unitsToSell - $unitsSold;
        $currentIndex = $isSourcingPhase ? array_search(self::PHASE_SUPPLY, $phaseKeys, true) : $this->currentPhaseIndex($input->status, $unitsLeftToSell, $phaseKeys);

        $phases = [];
        foreach ($phaseKeys as $index => $key) {
            $blockedReason = $blockedReasons[$key] ?? null;
            $state = $blockedReason !== null ? self::STATE_BLOCKED : $this->stateOf($index, $currentIndex);
            $phases[] = new CockpitPhase($key, $state, $counters[$key][0], $counters[$key][1], $blockedReason);
        }

        return new ProjectCockpit(
            $input->status,
            $phases,
            $this->nextAction($input, $uncoveredMaterials, $undeliveredJobs, $unitsLeftToSell, $isSourcingPhase, $purchasesToDeliverCount),
            $purchasesToDeliverCount,
            $input->purchasesToDeliverUnknownCount,
        );
    }

    /**
     * @param list<CockpitBomLine> $lines
     *
     * @return list<CockpitBomLine>
     */
    private function undelivered(array $lines): array
    {
        return array_values(array_filter(
            $lines,
            static fn (CockpitBomLine $line): bool => $line->fulfilledQuantity < $line->requiredQuantity,
        ));
    }

    /**
     * @param list<CockpitBomLine> $jobLines
     */
    private function productionStarted(array $jobLines): bool
    {
        foreach ($jobLines as $line) {
            if ($line->matchedRuns > self::NONE || $line->deliveredRuns > self::NONE || $line->fulfilledQuantity > self::NONE) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<CockpitBomLine> $jobLines
     *
     * @return list<CockpitBomLine>
     */
    private function undeliveredJobs(array $jobLines): array
    {
        return array_values(array_filter(
            $this->undelivered($jobLines),
            static fn (CockpitBomLine $line): bool => $line->runs === null || $line->deliveredRuns < $line->runs,
        ));
    }

    /**
     * @param list<CockpitBomLine> $finalLines
     * @param array<int, int>      $soldQuantityByTypeId
     */
    private function soldUnitsOf(array $finalLines, array $soldQuantityByTypeId): int
    {
        $requiredByTypeId = [];
        foreach ($finalLines as $line) {
            $requiredByTypeId[$line->typeId] = array_key_exists($line->typeId, $requiredByTypeId)
                ? $requiredByTypeId[$line->typeId] + $line->requiredQuantity
                : $line->requiredQuantity;
        }

        $soldUnits = self::NONE;
        foreach ($requiredByTypeId as $typeId => $requiredQuantity) {
            $soldUnits += min($requiredQuantity, array_key_exists($typeId, $soldQuantityByTypeId) ? $soldQuantityByTypeId[$typeId] : self::NONE);
        }

        return $soldUnits;
    }

    /**
     * @return array<string, CockpitBlockedReason>
     */
    private function blockedReasons(ProjectStatus $status, int $uncoveredMaterialCount, int $undeliveredJobCount, bool $isSourcingPhase): array
    {
        $reasons = [];

        if (!$isSourcingPhase && \in_array($status, [ProjectStatus::InProgress, ProjectStatus::Selling], true) && $uncoveredMaterialCount > self::NONE) {
            $reasons[self::PHASE_SUPPLY] = new CockpitBlockedReason(self::BLOCKED_MATERIALS_MISSING, $uncoveredMaterialCount);
        }

        if ($status === ProjectStatus::Selling && $undeliveredJobCount > self::NONE) {
            $reasons[self::PHASE_PRODUCE] = new CockpitBlockedReason(self::BLOCKED_JOBS_UNFINISHED, $undeliveredJobCount);
        }

        return $reasons;
    }

    /**
     * @param list<string> $phaseKeys
     */
    private function currentPhaseIndex(ProjectStatus $status, int $unitsLeftToSell, array $phaseKeys): int
    {
        $currentKey = match ($status) {
            ProjectStatus::Draft => self::PHASE_PREPARE,
            ProjectStatus::Published => self::PHASE_SUPPLY,
            ProjectStatus::InProgress => self::PHASE_PRODUCE,
            ProjectStatus::Selling => $unitsLeftToSell > self::NONE ? self::PHASE_SELL : self::PHASE_CLOSE,
            ProjectStatus::Completed => null,
        };

        return $currentKey === null ? \count($phaseKeys) : (int) array_search($currentKey, $phaseKeys, true);
    }

    private function stateOf(int $index, int $currentIndex): string
    {
        return match (true) {
            $index < $currentIndex => self::STATE_DONE,
            $index === $currentIndex => self::STATE_CURRENT,
            default => self::STATE_UPCOMING,
        };
    }

    /**
     * @param list<CockpitBomLine> $uncoveredMaterials
     * @param list<CockpitBomLine> $undeliveredJobs
     */
    private function nextAction(ProjectCockpitInput $input, array $uncoveredMaterials, array $undeliveredJobs, int $unitsLeftToSell, bool $isSourcingPhase, int $purchasesToDeliverCount): CockpitNextAction
    {
        if ($input->status === ProjectStatus::Completed) {
            return $this->closedProjectAction($input);
        }

        if ($input->viewerIsManager && $input->pendingJoinRequestCount > self::NONE) {
            return new CockpitNextAction(self::ACTION_REVIEW_JOIN_REQUESTS, false, self::TAB_MEMBERS, null, null, null, null, $input->pendingJoinRequestCount);
        }

        if ($input->viewerIsManager && $input->pendingContributionCount > self::NONE) {
            return new CockpitNextAction(self::ACTION_REVIEW_CONTRIBUTIONS, false, self::TAB_CONTRIBUTIONS, null, null, null, null, $input->pendingContributionCount);
        }

        return match ($input->status) {
            ProjectStatus::Draft => $this->managerStatusAction($input, self::ACTION_START_PROJECT, ProjectStatus::InProgress),
            ProjectStatus::Published => $uncoveredMaterials !== []
                ? $this->sourceMaterial($input, $uncoveredMaterials)
                : $this->managerStatusAction($input, self::ACTION_START_PROJECT, ProjectStatus::InProgress),
            ProjectStatus::InProgress => $this->inProgressAction($input, $uncoveredMaterials, $undeliveredJobs, $isSourcingPhase, $purchasesToDeliverCount),
            ProjectStatus::Selling => $unitsLeftToSell > self::NONE
                ? new CockpitNextAction(self::ACTION_RECORD_SALE, false, self::TAB_SALES, null, null, null, null, $unitsLeftToSell)
                : $this->managerStatusAction($input, self::ACTION_COMPLETE_PROJECT, ProjectStatus::Completed),
        };
    }

    private function closedProjectAction(ProjectCockpitInput $input): CockpitNextAction
    {
        if (!$input->personalUse && $input->unreceivedTransferCount !== null && $input->unreceivedTransferCount > self::NONE) {
            return new CockpitNextAction(self::ACTION_SETTLE_TRANSFERS, false, self::TAB_FINANCES, null, null, null, null, $input->unreceivedTransferCount);
        }

        return new CockpitNextAction(self::ACTION_COPY_RECAP, false, self::TAB_FINANCES, null, null, null, null, null);
    }

    /**
     * @param list<CockpitBomLine> $uncoveredMaterials
     * @param list<CockpitBomLine> $undeliveredJobs
     */
    private function inProgressAction(ProjectCockpitInput $input, array $uncoveredMaterials, array $undeliveredJobs, bool $isSourcingPhase, int $purchasesToDeliverCount): CockpitNextAction
    {
        if ($uncoveredMaterials !== []) {
            return $this->sourceMaterial($input, $uncoveredMaterials, !$isSourcingPhase);
        }

        if ($purchasesToDeliverCount > self::NONE) {
            return new CockpitNextAction(self::ACTION_DELIVER_PURCHASES, false, self::TAB_MATERIALS, null, null, null, null, $purchasesToDeliverCount);
        }

        if ($undeliveredJobs !== []) {
            $jobsToLaunch = $this->jobsToLaunch($undeliveredJobs);

            return $jobsToLaunch !== [] ? $this->launchJob($jobsToLaunch) : $this->awaitJobs($undeliveredJobs);
        }

        return $input->personalUse
            ? $this->managerStatusAction($input, self::ACTION_COMPLETE_PROJECT, ProjectStatus::Completed)
            : $this->managerStatusAction($input, self::ACTION_START_SELLING, ProjectStatus::Selling);
    }

    /**
     * @param non-empty-list<CockpitBomLine> $uncoveredMaterials
     */
    private function sourceMaterial(ProjectCockpitInput $input, array $uncoveredMaterials, bool $blocked = false): CockpitNextAction
    {
        usort($uncoveredMaterials, fn (CockpitBomLine $first, CockpitBomLine $second): int => $this->compareMaterialsToSource($first, $second));
        $line = $uncoveredMaterials[0];

        return new CockpitNextAction(
            self::ACTION_SOURCE_MATERIAL,
            $blocked,
            self::TAB_MATERIALS,
            null,
            $line->id,
            $line->typeId,
            $line->typeName,
            $input->materialConsumptionUnknown ? null : $line->requiredQuantity - $line->fulfilledQuantity,
        );
    }

    private function compareMaterialsToSource(CockpitBomLine $first, CockpitBomLine $second): int
    {
        $firstValue = $this->remainingValueOf($first);
        $secondValue = $this->remainingValueOf($second);

        if ($firstValue !== null && $secondValue !== null) {
            return [$secondValue, $first->typeName] <=> [$firstValue, $second->typeName];
        }

        if ($firstValue !== null || $secondValue !== null) {
            return $firstValue !== null ? -1 : 1;
        }

        return [
            $second->requiredQuantity - $second->fulfilledQuantity,
            $first->typeName,
        ] <=> [
            $first->requiredQuantity - $first->fulfilledQuantity,
            $second->typeName,
        ];
    }

    private function remainingValueOf(CockpitBomLine $line): ?float
    {
        return $line->estimatedPrice === null
            ? null
            : ($line->requiredQuantity - $line->fulfilledQuantity) * $line->estimatedPrice;
    }

    /**
     * @param list<CockpitBomLine> $undeliveredJobs
     *
     * @return list<CockpitBomLine>
     */
    private function jobsToLaunch(array $undeliveredJobs): array
    {
        return array_values(array_filter(
            $undeliveredJobs,
            static fn (CockpitBomLine $line): bool => $line->runs === null || $line->runs > $line->matchedRuns,
        ));
    }

    /**
     * @param non-empty-list<CockpitBomLine> $runningJobs
     */
    private function awaitJobs(array $runningJobs): CockpitNextAction
    {
        $endsAt = null;
        foreach ($runningJobs as $line) {
            if ($line->latestJobEndDate !== null && ($endsAt === null || $line->latestJobEndDate > $endsAt)) {
                $endsAt = $line->latestJobEndDate;
            }
        }

        return new CockpitNextAction(self::ACTION_AWAIT_JOBS, false, self::TAB_MATERIALS, null, null, null, null, null, $endsAt);
    }

    /**
     * @param non-empty-list<CockpitBomLine> $undeliveredJobs
     */
    private function launchJob(array $undeliveredJobs): CockpitNextAction
    {
        usort($undeliveredJobs, fn (CockpitBomLine $first, CockpitBomLine $second): int => [
            $this->jobGroupRank($first),
            $first->typeName,
        ] <=> [
            $this->jobGroupRank($second),
            $second->typeName,
        ]);
        $line = $undeliveredJobs[0];
        $remainingRuns = $line->runs === null ? null : max(self::NONE, $line->runs - $line->matchedRuns);

        return new CockpitNextAction(self::ACTION_LAUNCH_JOB, false, self::TAB_MATERIALS, null, $line->id, $line->typeId, $line->typeName, $remainingRuns);
    }

    private function jobGroupRank(CockpitBomLine $line): int
    {
        if ($line->jobGroup === null || !array_key_exists($line->jobGroup, self::JOB_GROUP_RANK)) {
            throw new \UnexpectedValueException(sprintf('Unknown job group "%s" on BOM line %s', $line->jobGroup ?? 'null', $line->id));
        }

        return self::JOB_GROUP_RANK[$line->jobGroup];
    }

    private function managerStatusAction(ProjectCockpitInput $input, string $code, ProjectStatus $targetStatus): CockpitNextAction
    {
        return $this->managerAction($input, new CockpitNextAction($code, false, null, $targetStatus->value, null, null, null, null));
    }

    private function managerAction(ProjectCockpitInput $input, CockpitNextAction $action): CockpitNextAction
    {
        return $input->viewerIsManager
            ? $action
            : new CockpitNextAction(self::ACTION_NOTHING_TO_DO, false, null, null, null, null, null, null);
    }
}
