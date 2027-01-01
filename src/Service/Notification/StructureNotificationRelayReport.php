<?php

declare(strict_types=1);

namespace App\Service\Notification;

final readonly class StructureNotificationRelayReport
{
    public function __construct(
        public int $relayed = 0,
        public int $duplicates = 0,
        public int $stale = 0,
        public int $ignoredUnknownType = 0,
        public int $unreadable = 0,
        public int $characters = 0,
        public int $failedCharacters = 0,
        public int $timers = 0,
    ) {
    }

    public function merge(self $other): self
    {
        return new self(
            $this->relayed + $other->relayed,
            $this->duplicates + $other->duplicates,
            $this->stale + $other->stale,
            $this->ignoredUnknownType + $other->ignoredUnknownType,
            $this->unreadable + $other->unreadable,
            $this->characters + $other->characters,
            $this->failedCharacters + $other->failedCharacters,
            $this->timers + $other->timers,
        );
    }
}
