<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Industry\Domain\InventionSkills;

final readonly class InventorPlanning
{
    public function __construct(
        public InventionSkills $skills,
        public InventorPlanningFallback $fallback,
    ) {
    }
}
