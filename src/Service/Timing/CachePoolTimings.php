<?php

declare(strict_types=1);

namespace App\Service\Timing;

final readonly class CachePoolTimings
{
    /**
     * @param iterable<object> $pools
     */
    public function __construct(
        private iterable $pools,
        private RequestTiming $timing,
    ) {
    }

    public function flush(): void
    {
        foreach ($this->timedPools() as $pool) {
            $pool->drainInto($this->timing);
        }
    }

    public function discard(): void
    {
        foreach ($this->timedPools() as $pool) {
            $pool->discard();
        }
    }

    /**
     * @return iterable<TimedPool>
     */
    private function timedPools(): iterable
    {
        foreach ($this->pools as $pool) {
            if ($pool instanceof TimedPool) {
                yield $pool;
            }
        }
    }
}
