<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

enum InventorPlanningFallback: string
{
    case None = 'none';
    case NoInventor = 'no_inventor';
    case UnknownSkills = 'unknown_skills';
}
