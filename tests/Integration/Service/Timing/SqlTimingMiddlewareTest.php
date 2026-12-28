<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Timing;

use App\Service\Timing\RequestTiming;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Exception as DbalException;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1904')]
final class SqlTimingMiddlewareTest extends IntegrationTestCase
{
    public function testEveryStatementSentThroughTheConnectionIsCountedAndTimed(): void
    {
        $connection = $this->em->getConnection();
        $connection->executeQuery('SELECT 1')->free();
        $timing = self::getContainer()->get(RequestTiming::class);
        $timing->reset();

        $connection->executeQuery('SELECT pg_sleep(0.02)')->free();
        $statement = $connection->prepare('SELECT CAST(:quantity AS INTEGER)');
        $statement->bindValue('quantity', 34);
        $statement->executeQuery()->free();
        $connection->executeStatement('SET LOCAL statement_timeout = 5000');
        $connection->prepare('SELECT 2');
        $connection->beginTransaction();
        $connection->commit();
        $connection->beginTransaction();
        try {
            $connection->executeQuery('SELECT * FROM table_that_does_not_exist');
            self::fail('The statement on a missing table did not fail');
        } catch (DbalException) {
        }
        $connection->rollBack();

        $header = $timing->headerValue(60_000.0);
        self::assertSame(1, preg_match('/sql;dur=(\d+\.\d);desc="(\d+) queries"/', $header, $matches), $header);
        self::assertSame(8, (int) $matches[2]);
        self::assertGreaterThanOrEqual(20.0, (float) $matches[1]);
    }
}
