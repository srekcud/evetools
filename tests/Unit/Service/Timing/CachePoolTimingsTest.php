<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Timing;

use App\Service\Timing\CachePoolTimings;
use App\Service\Timing\RequestTiming;
use App\Service\Timing\TimedCachePool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(CachePoolTimings::class)]
#[Group('issue-2043')]
final class CachePoolTimingsTest extends TestCase
{
    public function testFlushAddsEveryPoolToTheRequestTiming(): void
    {
        $first = new TimedCachePool(new ArrayAdapter());
        $second = new TimedCachePool(new ArrayAdapter());
        $first->getItem('a');
        $second->getItem('b');
        $second->getItem('c');
        $timing = new RequestTiming();

        (new CachePoolTimings([$first, $second], $timing))->flush();

        self::assertStringContainsString('desc="3 reads, 3 misses"', $timing->headerValue(1000.0));
    }

    public function testFlushTwiceDoesNotCountTheSameCallsTwice(): void
    {
        $pool = new TimedCachePool(new ArrayAdapter());
        $pool->getItem('a');
        $timing = new RequestTiming();
        $pools = new CachePoolTimings([$pool], $timing);

        $pools->flush();
        $pools->flush();

        self::assertStringContainsString('desc="1 reads, 1 misses"', $timing->headerValue(1000.0));
    }

    public function testDiscardDropsWhatTheEarlierRequestLeftBehind(): void
    {
        $pool = new TimedCachePool(new ArrayAdapter());
        $pool->getItem('left-over');
        $timing = new RequestTiming();
        $pools = new CachePoolTimings([$pool], $timing);

        $pools->discard();
        $pools->flush();

        self::assertStringContainsString('desc="0 reads, 0 misses"', $timing->headerValue(1000.0));
    }

    public function testFlushIgnoresAPoolThatIsNotTimed(): void
    {
        $timing = new RequestTiming();

        (new CachePoolTimings([new ArrayAdapter()], $timing))->flush();

        self::assertStringContainsString('desc="0 reads, 0 misses"', $timing->headerValue(1000.0));
    }
}
