<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Timing;

use App\Service\Timing\RequestTiming;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(RequestTiming::class)]
#[Group('issue-1904')]
#[Group('issue-2043')]
#[Group('issue-2077')]
final class RequestTimingTest extends TestCase
{
    public function testHeaderValueListsTotalSqlEsiCacheHitsAndTheRemainder(): void
    {
        $timing = new RequestTiming();
        $timing->recordSql(300.0);
        $timing->recordSql(200.1);
        $timing->recordSql(30.0, counted: false);
        $timing->recordEsiTime(120.0);
        $timing->recordEsiCall();
        $timing->recordEsiCall();
        $timing->recordEsiCall();
        $timing->recordEsiCacheHit();
        $timing->recordEsiCacheHit();

        self::assertSame(
            'total;dur=812.4, sql;dur=530.1;desc="2 queries", esi;dur=120.0;desc="3 calls", esi-cache;desc="2 hits", cache;dur=0.0;desc="0 reads, 0 misses", hydrate;dur=0.0, gc;dur=0.0;desc="0 runs", peak-memory;desc="0.0 MiB", other;dur=162.3',
            $timing->headerValue(812.4),
        );
    }

    public function testCachePoolAndHydrationTimesAreListedAndLeftOutOfTheRemainder(): void
    {
        $timing = new RequestTiming();
        $timing->recordSql(100.0);
        $timing->recordCache(40.0, 5, 1);
        $timing->recordCache(10.0, 2, 1);
        $timing->recordHydration(60.0);
        $timing->recordHydration(15.0);

        self::assertSame(
            'total;dur=300.0, sql;dur=100.0;desc="1 queries", esi;dur=0.0;desc="0 calls", esi-cache;desc="0 hits", cache;dur=50.0;desc="7 reads, 2 misses", hydrate;dur=75.0, gc;dur=0.0;desc="0 runs", peak-memory;desc="0.0 MiB", other;dur=75.0',
            $timing->headerValue(300.0),
        );
    }

    public function testGarbageCollectionAndPeakMemoryAreListedAndLeftInTheRemainder(): void
    {
        $timing = new RequestTiming();
        $timing->recordSql(100.0);
        $timing->recordGarbageCollection(12.34, 3);
        $timing->recordPeakMemory(25 * 1_048_576 + 524_288);

        self::assertSame(
            'total;dur=300.0, sql;dur=100.0;desc="1 queries", esi;dur=0.0;desc="0 calls", esi-cache;desc="0 hits", cache;dur=0.0;desc="0 reads, 0 misses", hydrate;dur=0.0, gc;dur=12.3;desc="3 runs", peak-memory;desc="25.5 MiB", other;dur=200.0',
            $timing->headerValue(300.0),
        );
    }

    public function testGarbageCollectionAccumulatesOverSeveralRecordings(): void
    {
        $timing = new RequestTiming();
        $timing->recordGarbageCollection(4.0, 1);
        $timing->recordGarbageCollection(6.0, 2);

        self::assertStringContainsString('gc;dur=10.0;desc="3 runs"', $timing->headerValue(100.0));
    }

    public function testTheRemainderIsNeverNegative(): void
    {
        $timing = new RequestTiming();
        $timing->recordSql(8.0);
        $timing->recordEsiTime(5.0);

        self::assertSame(
            'total;dur=10.0, sql;dur=8.0;desc="1 queries", esi;dur=5.0;desc="0 calls", esi-cache;desc="0 hits", cache;dur=0.0;desc="0 reads, 0 misses", hydrate;dur=0.0, gc;dur=0.0;desc="0 runs", peak-memory;desc="0.0 MiB", other;dur=0.0',
            $timing->headerValue(10.0),
        );
    }

    public function testResetPutsEveryCounterBackToZero(): void
    {
        $timing = new RequestTiming();
        $timing->recordSql(40.0);
        $timing->recordEsiTime(25.0);
        $timing->recordEsiCall();
        $timing->recordEsiCacheHit();
        $timing->recordCache(12.0, 3, 2);
        $timing->recordHydration(9.0);
        $timing->recordGarbageCollection(4.0, 2);
        $timing->recordPeakMemory(8_388_608);

        $timing->reset();

        self::assertSame(
            'total;dur=90.0, sql;dur=0.0;desc="0 queries", esi;dur=0.0;desc="0 calls", esi-cache;desc="0 hits", cache;dur=0.0;desc="0 reads, 0 misses", hydrate;dur=0.0, gc;dur=0.0;desc="0 runs", peak-memory;desc="0.0 MiB", other;dur=90.0',
            $timing->headerValue(90.0),
        );
    }
}
