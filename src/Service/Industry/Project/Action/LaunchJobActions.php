<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\StructureAccessStatus;
use App\Service\Industry\Project\ProjectChainLoader;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\StructureAccess\MemberStructureAccess;
use App\Service\Industry\Project\StructureAccess\StructureIds;

final readonly class LaunchJobActions implements ProjectActionSource
{
    public function __construct(
        private ActionPlaceResolver $placeResolver,
        private MemberStructureAccess $memberAccess,
        private ProjectLineReservations $reservations,
        private ProjectContainerFulfillment $containerFulfillment,
        private LaunchJobSplitter $splitter,
        private ProjectChainLoader $chainLoader,
        private LaunchSplitOverheads $splitOverheads,
    ) {
    }

    public function actionsOf(IndustryProject $project, User $user): array
    {
        if (ProjectStatus::InProgress !== $project->getStatus()) {
            return [];
        }

        $reservations = ReservationsSeenByMember::of($this->reservations->of($project), $user);
        $fulfillments = $this->containerFulfillment->of($project);
        $candidates = [];
        foreach ($project->getBomItems() as $line) {
            if (!$line->isJob()) {
                continue;
            }

            $runs = $fulfillments->runsOf($line);
            if (null !== $runs && ($runs <= $line->getCountedRuns() || $line->getDeliveredRuns() >= $runs)) {
                continue;
            }

            $heldByOthers = $reservations->heldByOthersOn($line);
            if ([] !== $heldByOthers && !$reservations->isHeldByViewerOn($line)) {
                continue;
            }

            $place = $this->placeResolver->ofStep($line, $project->getOwner());
            $access = $this->accessOf($place, $user);
            if (StructureAccessStatus::Denied === $access) {
                continue;
            }

            $candidates[] = ['line' => $line, 'remainingRuns' => null === $runs ? null : $runs - $line->getCountedRuns(), 'place' => $place, 'access' => $access, 'heldByOthers' => $heldByOthers];
        }

        $candidates = $this->readyToStart($project, $fulfillments, $candidates);
        $jobsByLineId = $this->splitter->splitsOf($project, $user, $this->remainingRunsByLineId($candidates));

        $actions = [];
        foreach ($candidates as $candidate) {
            $line = $candidate['line'];
            $jobs = $jobsByLineId[$line->getId()->toRfc4122()] ?? [];
            $actions[] = new PlacedAction(
                $project->getId()->toRfc4122(),
                $project->getDisplayName(),
                PlacedActionCode::LaunchJob,
                $line->getId()->toRfc4122(),
                $line->getTypeId(),
                $line->getTypeName(),
                $candidate['remainingRuns'],
                $candidate['place'],
                $candidate['access'],
                $candidate['heldByOthers'],
                $jobs,
                $line->getActivityType(),
                null === $candidate['remainingRuns'] ? null : $this->splitOverheads->of($project, $line, $candidate['remainingRuns'], $jobs),
            );
        }

        return $actions;
    }

    /**
     * @template TCandidate of array{line: IndustryProjectBomLine}
     *
     * @param list<TCandidate> $candidates
     *
     * @return list<TCandidate>
     */
    private function readyToStart(IndustryProject $project, ProjectLineFulfillments $fulfillments, array $candidates): array
    {
        if ([] === $candidates) {
            return [];
        }

        $launchableLineIds = $this->chainLoader->launchableJobLineIdsOf($project, array_values($project->getBomItems()->toArray()), $fulfillments);

        return array_values(array_filter(
            $candidates,
            static fn (array $candidate): bool => \in_array($candidate['line']->getId()->toRfc4122(), $launchableLineIds, true),
        ));
    }

    /**
     * @param list<array{line: IndustryProjectBomLine, remainingRuns: int|null}> $candidates
     *
     * @return array<string, int>
     */
    private function remainingRunsByLineId(array $candidates): array
    {
        $remainingRuns = [];
        foreach ($candidates as $candidate) {
            if (null !== $candidate['remainingRuns']) {
                $remainingRuns[$candidate['line']->getId()->toRfc4122()] = $candidate['remainingRuns'];
            }
        }

        return $remainingRuns;
    }

    private function accessOf(ActionPlace $place, User $user): ?StructureAccessStatus
    {
        if (ActionPlace::KIND_STATION !== $place->kind || null === $place->locationId || !StructureIds::isStructure($place->locationId)) {
            return null;
        }

        return $this->memberAccess->of($user, $place->locationId);
    }
}
