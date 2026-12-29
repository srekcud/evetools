<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\User;

final readonly class NoFreeJobSlots implements FreeJobSlots
{
    public function of(IndustryProject $project, User $viewer): FreeJobSlotsByCharacter
    {
        return new FreeJobSlotsByCharacter();
    }
}
