<?php

declare(strict_types=1);

namespace App\Doctrine\Timing;

use App\Service\Timing\RequestTiming;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

final class SqlTimingDriver extends AbstractDriverMiddleware
{
    public function __construct(
        Driver $driver,
        private readonly RequestTiming $timing,
    ) {
        parent::__construct($driver);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function connect(#[\SensitiveParameter] array $params): Connection
    {
        return new SqlTimingConnection(parent::connect($params), $this->timing);
    }
}
