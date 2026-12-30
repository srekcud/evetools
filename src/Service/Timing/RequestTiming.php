<?php

declare(strict_types=1);

namespace App\Service\Timing;

use Symfony\Contracts\Service\ResetInterface;

final class RequestTiming implements ResetInterface
{
    private const int BYTES_PER_MEBIBYTE = 1_048_576;

    private float $sqlMs = 0.0;
    private int $sqlQueries = 0;
    private float $esiMs = 0.0;
    private int $esiCalls = 0;
    private int $esiCacheHits = 0;
    private float $cacheMs = 0.0;
    private int $cacheReads = 0;
    private int $cacheMisses = 0;
    private float $hydrationMs = 0.0;
    private float $garbageCollectionMs = 0.0;
    private int $garbageCollectionRuns = 0;
    private int $peakMemoryBytes = 0;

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

    public function recordCache(float $ms, int $reads, int $misses): void
    {
        $this->cacheMs += $ms;
        $this->cacheReads += $reads;
        $this->cacheMisses += $misses;
    }

    public function recordHydration(float $ms): void
    {
        $this->hydrationMs += $ms;
    }

    public function recordGarbageCollection(float $ms, int $runs): void
    {
        $this->garbageCollectionMs += $ms;
        $this->garbageCollectionRuns += $runs;
    }

    public function recordPeakMemory(int $bytes): void
    {
        $this->peakMemoryBytes = max($this->peakMemoryBytes, $bytes);
    }

    public function headerValue(float $totalMs): string
    {
        return sprintf(
            'total;dur=%.1F, sql;dur=%.1F;desc="%d queries", esi;dur=%.1F;desc="%d calls", esi-cache;desc="%d hits", cache;dur=%.1F;desc="%d reads, %d misses", hydrate;dur=%.1F, gc;dur=%.1F;desc="%d runs", peak-memory;desc="%.1F MiB", other;dur=%.1F',
            $totalMs,
            $this->sqlMs,
            $this->sqlQueries,
            $this->esiMs,
            $this->esiCalls,
            $this->esiCacheHits,
            $this->cacheMs,
            $this->cacheReads,
            $this->cacheMisses,
            $this->hydrationMs,
            $this->garbageCollectionMs,
            $this->garbageCollectionRuns,
            $this->peakMemoryBytes / self::BYTES_PER_MEBIBYTE,
            max(0.0, $totalMs - $this->sqlMs - $this->esiMs - $this->cacheMs - $this->hydrationMs),
        );
    }

    public function reset(): void
    {
        $this->sqlMs = 0.0;
        $this->sqlQueries = 0;
        $this->esiMs = 0.0;
        $this->esiCalls = 0;
        $this->esiCacheHits = 0;
        $this->cacheMs = 0.0;
        $this->cacheReads = 0;
        $this->cacheMisses = 0;
        $this->hydrationMs = 0.0;
        $this->garbageCollectionMs = 0.0;
        $this->garbageCollectionRuns = 0;
        $this->peakMemoryBytes = 0;
    }
}
