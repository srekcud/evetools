<?php

declare(strict_types=1);

namespace App\Service\Timing;

interface TimedPool
{
    public function drainInto(RequestTiming $timing): void;

    public function discard(): void;
}
