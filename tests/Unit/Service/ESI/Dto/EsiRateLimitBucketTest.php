<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI\Dto;

use App\Service\ESI\Dto\EsiRateLimitBucket;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EsiRateLimitBucket::class)]
final class EsiRateLimitBucketTest extends TestCase
{
    public function testTheCachedShapeWrittenBeforeTheDtoIsReadBack(): void
    {
        $cached = ['group' => 'assets', 'limit' => 150, 'windowSeconds' => 900, 'remaining' => 140, 'observedAt' => 1000, 'retryUntil' => null];

        $bucket = EsiRateLimitBucket::fromCache($cached);

        self::assertSame('assets', $bucket->group);
        self::assertSame(150, $bucket->limit);
        self::assertSame(900, $bucket->windowSeconds);
        self::assertSame(140, $bucket->remaining);
        self::assertSame(1000, $bucket->observedAt);
        self::assertNull($bucket->retryUntil);
        self::assertSame($cached, $bucket->toCache());
    }

    public function testARetryDeadlineSurvivesTheRoundTrip(): void
    {
        $bucket = new EsiRateLimitBucket('market', 600, 3600, 0, 2000, 2120);

        self::assertSame(2120, EsiRateLimitBucket::fromCache($bucket->toCache())->retryUntil);
    }
}
