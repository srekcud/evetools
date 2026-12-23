<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectLineReservation;
use App\Repository\IndustryProjectLineReservationRepository;
use App\Service\Memory\ReadScopeMemory;

final readonly class ProjectLineReservations
{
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
        return $this->reservations->findByProject($project);
    }
}
