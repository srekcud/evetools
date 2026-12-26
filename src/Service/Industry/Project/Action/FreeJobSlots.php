<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\User;

interface FreeJobSlots
{
    /**
     * @return array{manufacturing: array<string, int>, reaction: array<string, int>} free slots by character name, characters with unknown skills left out
     */
    public function of(IndustryProject $project, User $viewer): array;
}
