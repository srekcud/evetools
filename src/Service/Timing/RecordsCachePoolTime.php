<?php

declare(strict_types=1);

namespace App\Service\Timing;

trait RecordsCachePoolTime
{
    private const int MILLISECONDS_PER_SECOND = 1000;
    private const string EXISTENCE_CHECK = 'hasItem';

    private float $callbackMs = 0.0;

    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        $timedCallback = function (mixed $item, bool &$save) use ($callback): mixed {
            return Stopwatch::measure(
                static function () use ($callback, $item, &$save): mixed {
                    return $callback($item, $save);
                },
                function (float $ms): void {
                    $this->callbackMs += $ms;
                },
            );
        };

        return parent::get($key, $timedCallback, $beta, $metadata);
    }

    public function drainInto(RequestTiming $timing): void
    {
        $poolMs = 0.0;
        $reads = 0;
        $misses = 0;
        foreach ($this->getCalls() as $call) {
            if (!isset($call->end)) {
                continue;
            }
            $poolMs += ($call->end - $call->start) * self::MILLISECONDS_PER_SECOND;
            if ($call->name === self::EXISTENCE_CHECK) {
                ++$reads;
                $misses += \is_array($call->result) && \in_array(false, $call->result, true) ? 1 : 0;
                continue;
            }
            $reads += $call->hits + $call->misses;
            $misses += $call->misses;
        }
        $timing->recordCache(max(0.0, $poolMs - $this->callbackMs), $reads, $misses);
        $this->discard();
    }

    public function reset(): void
    {
        $this->discard();
    }

    public function discard(): void
    {
        $this->clearCalls();
        $this->callbackMs = 0.0;
    }
}
