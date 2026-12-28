<?php

declare(strict_types=1);

namespace App\Doctrine\Timing;

use App\Service\Timing\RequestTiming;
use App\Service\Timing\Stopwatch;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class SqlTimingStatement extends AbstractStatementMiddleware
{
    public function __construct(
        Statement $statement,
        private readonly RequestTiming $timing,
    ) {
        parent::__construct($statement);
    }

    public function execute(): Result
    {
        return Stopwatch::measure(fn (): Result => parent::execute(), $this->timing->recordSql(...));
    }
}
