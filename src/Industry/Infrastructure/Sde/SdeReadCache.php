<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

interface SdeReadCache
{
    /**
     * @template T
     *
     * @param \Closure(): T $load
     *
     * @return T
     */
    public function remember(string $key, \Closure $load): mixed;
}
