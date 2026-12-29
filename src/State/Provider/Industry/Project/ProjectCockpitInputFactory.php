<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectSale;
use App\Entity\User;
use App\Service\Industry\Project\CockpitBomLine;
use App\Service\Industry\Project\ProjectCockpitInput;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\ProjectSettlement;
use App\Service\Industry\Project\SettlementTransfer;

final readonly class ProjectCockpitInputFactory
{
    private const int NONE = 0;
    private const array RUNNING_JOB_STATUSES = [CachedIndustryJob::STATUS_ACTIVE, CachedIndustryJob::STATUS_PAUSED, CachedIndustryJob::STATUS_READY];

    public function create(IndustryProject $project, User $user, ?ProjectLineFulfillments $fulfillments = null, ?ProjectSettlement $settlement = null): ProjectCockpitInput
    {
        $fulfillments ??= ProjectLineFulfillments::none();

        return new ProjectCockpitInput(
            $project->getStatus(),
            $project->getItems()->count(),
            array_values($project->getBomItems()->map(fn (IndustryProjectBomLine $line): CockpitBomLine => $this->toCockpitBomLine($line, $fulfillments))->toArray()),
            $this->soldQuantityByTypeId($project),
            $project->pendingContributionCountReviewableBy($user),
            $project->isManagedBy($user),
            $this->unreceivedTransferCount($settlement),
            $project->pendingJoinRequestCount(),
            $this->purchasesToDeliverCount($project, $fulfillments),
            $project->isPersonalUse(),
            $fulfillments->isConsumptionUnknown(),
            $this->purchasesToDeliverUnknownCount($project, $fulfillments),
        );
    }

    private function unreceivedTransferCount(?ProjectSettlement $settlement): ?int
    {
        if ($settlement === null || $settlement->transfers === null) {
            return null;
        }

        return \count(array_filter($settlement->transfers, static fn (SettlementTransfer $transfer): bool => !$transfer->isReceived()));
    }

    private function purchasesToDeliverCount(IndustryProject $project, ProjectLineFulfillments $fulfillments): int
    {
        return \count(array_filter(
            $project->getBomItems()->toArray(),
            static function (IndustryProjectBomLine $line) use ($fulfillments): bool {
                $missingQuantity = $fulfillments->missingPurchasedQuantityOf($line);

                return null !== $missingQuantity && $missingQuantity > self::NONE;
            },
        ));
    }

    private function purchasesToDeliverUnknownCount(IndustryProject $project, ProjectLineFulfillments $fulfillments): int
    {
        return \count(array_filter(
            $project->getBomItems()->toArray(),
            fn (IndustryProjectBomLine $line): bool => $this->hasPurchase($line) && null === $fulfillments->missingPurchasedQuantityOf($line),
        ));
    }

    private function hasPurchase(IndustryProjectBomLine $line): bool
    {
        foreach ($line->getPurchases() as $purchase) {
            if ($purchase->getQuantity() > self::NONE) {
                return true;
            }
        }

        return false;
    }

    private function toCockpitBomLine(IndustryProjectBomLine $line, ProjectLineFulfillments $fulfillments): CockpitBomLine
    {
        $runs = $fulfillments->runsOf($line);
        $countedRuns = $this->countedRunsWithin($line, $runs);

        return new CockpitBomLine(
            $line->getId()->toRfc4122(),
            $line->getTypeId(),
            $line->getTypeName(),
            $fulfillments->requiredOf($line),
            $fulfillments->fulfilledOf($line),
            $line->isJob(),
            $line->getJobGroup(),
            $runs,
            $countedRuns,
            $line->getDeliveredRuns(),
            $this->latestRunningJobEndDate($line),
            $line->getEstimatedPrice(),
        );
    }

    private function countedRunsWithin(IndustryProjectBomLine $line, ?int $netRuns): int
    {
        return null === $netRuns || $netRuns === $line->getRuns() ? $line->getCountedRuns() : min($line->getCountedRuns(), $netRuns);
    }

    private function latestRunningJobEndDate(IndustryProjectBomLine $line): ?\DateTimeImmutable
    {
        $latest = null;
        foreach ($line->getJobMatches() as $jobMatch) {
            $endDate = $jobMatch->getEndDate();
            if ($endDate === null || !\in_array($jobMatch->getStatus(), self::RUNNING_JOB_STATUSES, true)) {
                continue;
            }
            if ($latest === null || $endDate > $latest) {
                $latest = $endDate;
            }
        }

        return $latest;
    }

    /**
     * @return array<int, int>
     */
    private function soldQuantityByTypeId(IndustryProject $project): array
    {
        $soldQuantityByTypeId = [];

        /** @var IndustryProjectSale $sale */
        foreach ($project->getSales() as $sale) {
            $typeId = $sale->getTypeId();
            $soldQuantityByTypeId[$typeId] = array_key_exists($typeId, $soldQuantityByTypeId)
                ? $soldQuantityByTypeId[$typeId] + $sale->getQuantity()
                : $sale->getQuantity();
        }

        return $soldQuantityByTypeId;
    }
}
