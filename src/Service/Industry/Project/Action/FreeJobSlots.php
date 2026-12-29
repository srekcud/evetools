<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\User;

interface FreeJobSlots
{
    /**
     * Characters with unknown skills are left out.
     */
    public function of(IndustryProject $project, User $viewer): FreeJobSlotsByCharacter;
}
