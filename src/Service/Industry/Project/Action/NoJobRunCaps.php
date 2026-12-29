<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\User;

final readonly class NoJobRunCaps implements JobRunCaps
{
    public function capsOf(IndustryProject $project, User $viewer, array $lines, array $maxRunsByLineId, FreeJobSlotsByCharacter $freeSlots): array
    {
        return [];
    }
}
