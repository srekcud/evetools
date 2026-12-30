<?php

declare(strict_types=1);

namespace App\Service\Timing;

final readonly class GarbageCollectionSnapshot
{
    private const float MILLISECONDS_PER_SECOND = 1000.0;

    /**
     * @param \Closure(): array{runs: int, collector_time: float} $readStatus
     */
    private function __construct(
        private int $runs,
        private float $collectorSeconds,
        private \Closure $readStatus,
    ) {
    }

    /**
     * @param (\Closure(): array{runs: int, collector_time: float})|null $readStatus
     */
    public static function now(?\Closure $readStatus = null): self
    {
        $readStatus ??= static fn (): array => gc_status();
        $status = $readStatus();

        return new self($status['runs'], $status['collector_time'], $readStatus);
    }

    public function recordSinceInto(RequestTiming $timing): void
    {
        $current = ($this->readStatus)();
        $timing->recordGarbageCollection(
            ($current['collector_time'] - $this->collectorSeconds) * self::MILLISECONDS_PER_SECOND,
            $current['runs'] - $this->runs,
        );
    }
}
