<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\Character;
use App\Industry\Domain\InventionSkills;
use App\Service\Industry\InventorSkills;

final readonly class ProjectInventorSkills
{
    public function __construct(private InventorSkills $inventorSkills)
    {
    }

    public function planningOf(?Character $inventor, int $productTypeId, ?int $relicTypeId): InventorPlanning
    {
        if (null === $inventor) {
            return new InventorPlanning(new InventionSkills(), InventorPlanningFallback::NoInventor);
        }

        $levels = $this->inventorSkills->levelsFor($productTypeId, $inventor, $relicTypeId);
        if (!$levels->isKnown()) {
            return new InventorPlanning(new InventionSkills(), InventorPlanningFallback::UnknownSkills);
        }

        return new InventorPlanning($levels->planningSkills(), InventorPlanningFallback::None);
    }
}
