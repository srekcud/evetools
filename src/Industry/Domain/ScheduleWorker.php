<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class ScheduleWorker
{
    /**
     * @param list<HeldSlot> $heldSlots slots occupied by jobs already running, each freed at its end
     */
    public function __construct(
        public string $id,
        public int $manufacturingSlots,
        public int $reactionSlots,
        public int $laboratorySlots = 0,
        public array $heldSlots = [],
    ) {
    }
}
