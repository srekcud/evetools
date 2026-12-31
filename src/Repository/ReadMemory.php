<?php

declare(strict_types=1);

namespace App\Repository;

interface ReadMemory
{
    public function remember(string $namespace, string|int $key, \Closure $compute): mixed;
}
