<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

interface ApcuAccess
{
    public function isEnabled(): bool;

    public function usedMemoryBytes(): int;

    public function totalMemoryBytes(): int;

    public function startTime(): int;

    public function fetchCounter(string $key): ?int;

    public function incrementCounter(string $key, int $step): void;
}
