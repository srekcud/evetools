<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use App\Industry\Infrastructure\Sde\ApcuAccess;

final class InMemoryApcuAccess implements ApcuAccess
{
    public const int USED_MEMORY_BYTES = 12_582_912;
    public const int TOTAL_MEMORY_BYTES = 33_554_432;
    public const int START_TIME = 1_800_000_000;

    private array $counters = [];

    public function __construct(private readonly bool $enabled = true)
    {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function usedMemoryBytes(): int
    {
        return self::USED_MEMORY_BYTES;
    }

    public function totalMemoryBytes(): int
    {
        return self::TOTAL_MEMORY_BYTES;
    }

    public function startTime(): int
    {
        return self::START_TIME;
    }

    public function fetchCounter(string $key): ?int
    {
        return $this->counters[$key] ?? null;
    }

    public function incrementCounter(string $key, int $step): void
    {
        $this->counters[$key] = ($this->counters[$key] ?? 0) + $step;
    }

    public function hasNoCounter(): bool
    {
        return [] === $this->counters;
    }
}
