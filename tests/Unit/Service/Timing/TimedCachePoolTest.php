<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Timing;

use App\Service\Timing\RequestTiming;
use App\Service\Timing\TimedCachePool;
use App\Service\Timing\TimedTagAwareCachePool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Cache\CacheItem;
use Symfony\Contracts\Cache\ItemInterface;

#[CoversClass(TimedCachePool::class)]
#[CoversClass(TimedTagAwareCachePool::class)]
#[Group('issue-2043')]
final class TimedCachePoolTest extends TestCase
{
    public const int SLOW_READ_MICROSECONDS = 30_000;
    public const int SLOW_CALLBACK_MICROSECONDS = 80_000;
    private const float SLOW_READ_FLOOR_MS = 25.0;
    private const float CALLBACK_CEILING_MS = 40.0;

    public function testReadsAndMissesAreCountedPerKey(): void
    {
        $pool = new TimedCachePool(new ArrayAdapter());
        $item = $pool->getItem('known')->set('value');
        $pool->save($item);
        $pool->getItem('known');
        $pool->getItem('absent');
        iterator_to_array($pool->getItems(['known', 'absent', 'other']));
        $pool->hasItem('known');

        $timing = new RequestTiming();
        $pool->drainInto($timing);

        self::assertStringContainsString('desc="7 reads, 4 misses"', $timing->headerValue(1000.0));
    }

    public function testASlowReadIsTimed(): void
    {
        $pool = new TimedCachePool(new class extends ArrayAdapter {
            public function getItem(mixed $key): CacheItem
            {
                usleep(TimedCachePoolTest::SLOW_READ_MICROSECONDS);

                return parent::getItem($key);
            }
        });
        $pool->getItem('key');

        $timing = new RequestTiming();
        $pool->drainInto($timing);

        self::assertGreaterThanOrEqual(self::SLOW_READ_FLOOR_MS, $this->cacheMilliseconds($timing));
    }

    public function testTheTimeSpentRecomputingAMissInTheCallbackIsNotCacheTime(): void
    {
        $pool = new TimedCachePool(new ArrayAdapter());

        $value = $pool->get('key', static function (ItemInterface $item): string {
            usleep(TimedCachePoolTest::SLOW_CALLBACK_MICROSECONDS);

            return 'computed';
        });
        $pool->get('key', static fn (): string => 'not called');

        $timing = new RequestTiming();
        $pool->drainInto($timing);

        self::assertSame('computed', $value);
        self::assertLessThan(self::CALLBACK_CEILING_MS, $this->cacheMilliseconds($timing));
        self::assertStringContainsString('desc="2 reads, 1 misses"', $timing->headerValue(1000.0));
    }

    public function testDrainingEmptiesThePoolRecord(): void
    {
        $pool = new TimedCachePool(new ArrayAdapter());
        $pool->getItem('key');
        $pool->drainInto(new RequestTiming());

        $timing = new RequestTiming();
        $pool->drainInto($timing);

        self::assertStringContainsString('cache;dur=0.0;desc="0 reads, 0 misses"', $timing->headerValue(10.0));
    }

    public function testDiscardForgetsWhatWasRecordedSoFar(): void
    {
        $pool = new TimedCachePool(new ArrayAdapter());
        $pool->getItem('key');
        $pool->discard();

        $timing = new RequestTiming();
        $pool->drainInto($timing);

        self::assertStringContainsString('desc="0 reads, 0 misses"', $timing->headerValue(10.0));
    }

    public function testResetBetweenTwoRequestsForgetsWhatWasRecorded(): void
    {
        $pool = new TimedCachePool(new ArrayAdapter());
        $pool->get('key', static fn (): string => 'computed');
        $pool->reset();

        $timing = new RequestTiming();
        $pool->drainInto($timing);

        self::assertStringContainsString('cache;dur=0.0;desc="0 reads, 0 misses"', $timing->headerValue(10.0));
    }

    public function testTheTagAwareVariantTimesReadsAndStillInvalidatesTags(): void
    {
        $pool = new TimedTagAwareCachePool(new TagAwareAdapter(new ArrayAdapter()));
        $item = $pool->getItem('key')->set('value')->tag('group');
        $pool->save($item);
        $pool->getItem('key');

        $invalidated = $pool->invalidateTags(['group']);
        $pool->getItem('key');

        $timing = new RequestTiming();
        $pool->drainInto($timing);

        self::assertTrue($invalidated);
        self::assertStringContainsString('desc="3 reads, 2 misses"', $timing->headerValue(1000.0));
    }

    private function cacheMilliseconds(RequestTiming $timing): float
    {
        self::assertSame(1, preg_match('/cache;dur=(\d+\.\d);/', $timing->headerValue(60_000.0), $matches));

        return (float) $matches[1];
    }
}
