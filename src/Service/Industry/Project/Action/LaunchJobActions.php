<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\StructureAccessStatus;
use App\Industry\Domain\Runs;
use App\Repository\Sde\IndustryBlueprintRepository;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\StructureAccess\MemberStructureAccess;
use App\Service\Industry\Project\StructureAccess\StructureIds;

final readonly class LaunchJobActions implements ProjectActionSource
{
    public function __construct(
        private ActionPlaceResolver $placeResolver,
        private MemberStructureAccess $memberAccess,
        private ProjectLineReservations $reservations,
        private ProjectContainerFulfillment $containerFulfillment,
        private IndustryBlueprintRepository $blueprints,
    ) {
    }

    public function actionsOf(IndustryProject $project, User $user): array
    {
        if (ProjectStatus::InProgress !== $project->getStatus()) {
            return [];
        }

        $reservations = ReservationsSeenByMember::of($this->reservations->of($project), $user);
        $fulfillments = $this->containerFulfillment->of($project);
        $maxRunsByProduct = $this->blueprints->maxProductionLimitsByProduct(array_values(array_unique(array_map(
            static fn (IndustryProjectBomLine $line): int => $line->getTypeId(),
            array_filter($project->getBomItems()->toArray(), static fn (IndustryProjectBomLine $line): bool => $line->isJob()),
        ))));
        $actions = [];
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

            $remainingRuns = null === $runs ? null : $runs - $line->getCountedRuns();

            $actions[] = new PlacedAction(
                $project->getId()->toRfc4122(),
                $project->getName(),
                PlacedActionCode::LaunchJob,
                $line->getId()->toRfc4122(),
                $line->getTypeId(),
                $line->getTypeName(),
                $remainingRuns,
                $place,
                $access,
                $heldByOthers,
                null === $remainingRuns ? [] : $this->jobsOf($line, $remainingRuns, $maxRunsByProduct),
            );
        }

        return $actions;
    }

    /**
     * @param array<int, int> $maxRunsByProduct
     *
     * @return list<array{runs: int, count: int}>
     */
    private function jobsOf(IndustryProjectBomLine $line, int $remainingRuns, array $maxRunsByProduct): array
    {
        if (!$line->isManufacturingOrReactionJob() || !isset($maxRunsByProduct[$line->getTypeId()])) {
            return [];
        }

        $jobs = [];
        foreach (Runs::splitUnderCap(new Runs($remainingRuns), new Runs($maxRunsByProduct[$line->getTypeId()])) as $jobRuns) {
            $lastIndex = array_key_last($jobs);
            if (null !== $lastIndex && $jobs[$lastIndex]['runs'] === $jobRuns->value) {
                ++$jobs[$lastIndex]['count'];
                continue;
            }
            $jobs[] = ['runs' => $jobRuns->value, 'count' => 1];
        }

        return $jobs;
    }

    private function accessOf(ActionPlace $place, User $user): ?StructureAccessStatus
    {
        if (ActionPlace::KIND_STATION !== $place->kind || null === $place->locationId || !StructureIds::isStructure($place->locationId)) {
            return null;
        }

        return $this->memberAccess->of($user, $place->locationId);
    }
}
