<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Timing;

use App\Service\Timing\RequestTiming;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(RequestTiming::class)]
#[Group('issue-1904')]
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
            'total;dur=812.4, sql;dur=530.1;desc="2 queries", esi;dur=120.0;desc="3 calls", esi-cache;desc="2 hits", other;dur=162.3',
            $timing->headerValue(812.4),
        );
    }

    public function testTheRemainderIsNeverNegative(): void
    {
        $timing = new RequestTiming();
        $timing->recordSql(8.0);
        $timing->recordEsiTime(5.0);

        self::assertSame(
            'total;dur=10.0, sql;dur=8.0;desc="1 queries", esi;dur=5.0;desc="0 calls", esi-cache;desc="0 hits", other;dur=0.0',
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

        $timing->reset();

        self::assertSame(
            'total;dur=90.0, sql;dur=0.0;desc="0 queries", esi;dur=0.0;desc="0 calls", esi-cache;desc="0 hits", other;dur=90.0',
            $timing->headerValue(90.0),
        );
    }
}
