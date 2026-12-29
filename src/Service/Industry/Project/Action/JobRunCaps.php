<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Industry\Domain\Runs;

interface JobRunCaps
{
    /**
     * @param list<IndustryProjectBomLine> $lines
     * @param array<string, int>           $maxRunsByLineId
     *
     * @return array<string, Runs>
     */
    public function capsOf(IndustryProject $project, User $viewer, array $lines, array $maxRunsByLineId, FreeJobSlotsByCharacter $freeSlots): array;
}
