<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

final readonly class UncachedSdeReads implements SdeReadCache
{
    public function remember(string $key, \Closure $load): mixed
    {
        return $load();
    }
}
