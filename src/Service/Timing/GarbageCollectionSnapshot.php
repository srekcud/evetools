<?php

declare(strict_types=1);

namespace App\Service\Timing;

final readonly class GarbageCollectionSnapshot
{
    private const float MILLISECONDS_PER_SECOND = 1000.0;

    private function __construct(
        private int $runs,
        private float $collectorSeconds,
    ) {
    }

    public static function now(): self
    {
        $status = gc_status();

        return new self($status['runs'], $status['collector_time']);
    }

    public function recordSinceInto(RequestTiming $timing): void
    {
        $current = self::now();
        $timing->recordGarbageCollection(
            ($current->collectorSeconds - $this->collectorSeconds) * self::MILLISECONDS_PER_SECOND,
            $current->runs - $this->runs,
        );
    }
}
