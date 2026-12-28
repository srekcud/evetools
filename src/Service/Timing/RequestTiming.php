<?php

declare(strict_types=1);

namespace App\Service\Timing;

use Symfony\Contracts\Service\ResetInterface;

final class RequestTiming implements ResetInterface
{
    private float $sqlMs = 0.0;
    private int $sqlQueries = 0;
    private float $esiMs = 0.0;
    private int $esiCalls = 0;
    private int $esiCacheHits = 0;

    public function recordSql(float $ms, bool $counted = true): void
    {
        $this->sqlMs += $ms;
        $this->sqlQueries += $counted ? 1 : 0;
    }

    public function recordEsiTime(float $ms): void
    {
        $this->esiMs += $ms;
    }

    public function recordEsiCall(): void
    {
        ++$this->esiCalls;
    }

    public function recordEsiCacheHit(): void
    {
        ++$this->esiCacheHits;
    }

    public function headerValue(float $totalMs): string
    {
        return sprintf(
            'total;dur=%.1F, sql;dur=%.1F;desc="%d queries", esi;dur=%.1F;desc="%d calls", esi-cache;desc="%d hits", other;dur=%.1F',
            $totalMs,
            $this->sqlMs,
            $this->sqlQueries,
            $this->esiMs,
            $this->esiCalls,
            $this->esiCacheHits,
            max(0.0, $totalMs - $this->sqlMs - $this->esiMs),
        );
    }

    public function reset(): void
    {
        $this->sqlMs = 0.0;
        $this->sqlQueries = 0;
        $this->esiMs = 0.0;
        $this->esiCalls = 0;
        $this->esiCacheHits = 0;
    }
}
