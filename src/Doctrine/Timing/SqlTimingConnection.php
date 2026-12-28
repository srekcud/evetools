<?php

declare(strict_types=1);

namespace App\Doctrine\Timing;

use App\Service\Timing\RequestTiming;
use App\Service\Timing\Stopwatch;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class SqlTimingConnection extends AbstractConnectionMiddleware
{
    public function __construct(
        Connection $connection,
        private readonly RequestTiming $timing,
    ) {
        parent::__construct($connection);
    }

    public function prepare(string $sql): Statement
    {
        $statement = Stopwatch::measure(
            fn (): Statement => parent::prepare($sql),
            fn (float $ms) => $this->timing->recordSql($ms, counted: false),
        );

        return new SqlTimingStatement($statement, $this->timing);
    }

    public function query(string $sql): Result
    {
        return Stopwatch::measure(fn (): Result => parent::query($sql), $this->timing->recordSql(...));
    }

    public function exec(string $sql): int|string
    {
        return Stopwatch::measure(fn (): int|string => parent::exec($sql), $this->timing->recordSql(...));
    }

    public function beginTransaction(): void
    {
        Stopwatch::measure(function (): void { parent::beginTransaction(); }, $this->timing->recordSql(...));
    }

    public function commit(): void
    {
        Stopwatch::measure(function (): void { parent::commit(); }, $this->timing->recordSql(...));
    }

    public function rollBack(): void
    {
        Stopwatch::measure(function (): void { parent::rollBack(); }, $this->timing->recordSql(...));
    }
}
