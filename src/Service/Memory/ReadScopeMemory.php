<?php

declare(strict_types=1);

namespace App\Service\Memory;

use Symfony\Contracts\Service\ResetInterface;

final class ReadScopeMemory implements ResetInterface
{
    public function within(\Closure $read): mixed
    {
        return $read();
    }

    public function remember(string $namespace, string|int $key, \Closure $compute): mixed
    {
        return $compute();
    }

    public function reset(): void
    {
    }
}
