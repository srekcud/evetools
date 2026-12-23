<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectLineReservation;
use App\Repository\IndustryProjectLineReservationRepository;
use App\Service\Memory\ReadScopeMemory;

final readonly class ProjectLineReservations
{
    private const string PROJECT_RESERVATIONS = 'project-line-reservations';

    public function __construct(
        private IndustryProjectLineReservationRepository $reservations,
        private ReadScopeMemory $memory,
    ) {
    }

    /**
     * @return IndustryProjectLineReservation[]
     */
    public function of(IndustryProject $project): array
    {
        return $this->memory->remember(self::PROJECT_RESERVATIONS, $project->getId()->toRfc4122(), fn (): array => $this->reservations->findByProject($project));
    }
}
