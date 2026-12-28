<?php

declare(strict_types=1);

namespace App\Doctrine\Timing;

use App\Service\Timing\RequestTiming;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;

final readonly class SqlTimingMiddleware implements Middleware
{
    public function __construct(
        private RequestTiming $timing,
    ) {
    }

    public function wrap(Driver $driver): Driver
    {
        return new SqlTimingDriver($driver, $this->timing);
    }
}
