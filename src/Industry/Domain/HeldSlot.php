<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class HeldSlot
{
    public function __construct(
        public ActivityKind $activity,
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
    ) {
    }

    public function isHeldAt(\DateTimeImmutable $moment): bool
    {
        return $this->from <= $moment && $moment < $this->until;
    }
}
