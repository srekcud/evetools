<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Industry\Domain\HeldSlot;

final readonly class PlanningCharacter
{
    /**
     * @param array<int, int>|null $skillLevels skill id => level; null when no skill is cached (unknown, never level 0)
     * @param list<HeldSlot>       $heldSlots   slots occupied by the character's running jobs, whichever project they belong to
     */
    public function __construct(
        public string $name,
        public ?array $skillLevels,
        public ?int $manufacturingSlots,
        public ?int $reactionSlots,
        public ?int $scienceSlots,
        public array $heldSlots = [],
    ) {
    }
}
