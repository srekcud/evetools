<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

final readonly class PhpApcuAccess implements ApcuAccess
{
    private const string KEY_PREFIX = 'evetools.sde_cache.';

    public function isEnabled(): bool
    {
        return \function_exists('apcu_enabled') && apcu_enabled();
    }

    public function usedMemoryBytes(): int
    {
        return $this->totalMemoryBytes() - $this->memoryFigure('avail_mem');
    }

    public function totalMemoryBytes(): int
    {
        return $this->memoryFigure('num_seg') * $this->memoryFigure('seg_size');
    }

    public function startTime(): int
    {
        $cache = apcu_cache_info(true);
        if (false === $cache) {
            throw new \RuntimeException('APCu cache information is unavailable');
        }

        return (int) $cache['start_time'];
    }

    public function fetchCounter(string $key): ?int
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $value = apcu_fetch(self::KEY_PREFIX.$key, $found);

        return $found ? (int) $value : null;
    }

    public function incrementCounter(string $key, int $step): void
    {
        if ($this->isEnabled()) {
            apcu_inc(self::KEY_PREFIX.$key, $step);
        }
    }

    private function memoryFigure(string $name): int
    {
        $memory = apcu_sma_info(true);
        if (false === $memory) {
            throw new \RuntimeException('APCu memory information is unavailable');
        }

        return (int) $memory[$name];
    }
}
