<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Market;

use App\Service\Market\OrderBookStore;
use App\Tests\Unit\Service\ReadCountingCachePool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Contracts\Service\ResetInterface;

#[CoversClass(OrderBookStore::class)]
final class OrderBookStoreTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int MEXALLON = 36;
    private const int ISOGEN = 37;
    private const int TWO_HOURS = 7200;
    private const string LEGACY_SELL_KEY = 'jita_market_prices';
    private const string LEGACY_BUY_KEY = 'jita_market_buy_prices';
    private const string META_KEY = 'jita_market_meta';

    private MockClock $clock;
    private ReadCountingCachePool $cache;
    private OrderBookStore $store;

    protected function setUp(): void
    {
        $this->clock = new MockClock();
        $this->cache = new ReadCountingCachePool(new ArrayAdapter(clock: $this->clock));
        $this->store = new OrderBookStore($this->cache);
    }

    public function testStoreIsResettablePerProcess(): void
    {
        $this->assertInstanceOf(ResetInterface::class, $this->store);
    }

    public function testStoredOrderBooksAreReadBackPerTypeOnTheirOwnSide(): void
    {
        $this->store->storeOrderBooks(OrderBookStore::SELL_SIDE, [
            self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]],
            self::PYERITE => [['price' => 9.75, 'volume' => 410], ['price' => 10.0625, 'volume' => 275]],
        ]);
        $this->store->storeOrderBooks(OrderBookStore::BUY_SIDE, [
            self::TRITANIUM => [['price' => 3.375, 'volume' => 5300]],
        ]);

        $this->assertSame([
            self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]],
            self::PYERITE => [['price' => 9.75, 'volume' => 410], ['price' => 10.0625, 'volume' => 275]],
        ], $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM, self::PYERITE]));
        $this->assertSame(
            [self::TRITANIUM => [['price' => 3.375, 'volume' => 5300]]],
            $this->store->readOrderBooks(OrderBookStore::BUY_SIDE, [self::TRITANIUM]),
        );
        $this->assertTrue($this->cache->getItem('jita_orders_sell_34')->isHit());
        $this->assertTrue($this->cache->getItem('jita_orders_buy_34')->isHit());
        $this->assertFalse($this->cache->getItem('jita_orders_buy_35')->isHit());
    }

    public function testStoredOrderBooksExpireAfterTwoHours(): void
    {
        $this->store->storeOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]]]);

        $this->clock->sleep(self::TWO_HOURS - 1);
        $this->assertTrue($this->cache->getItem('jita_orders_sell_34')->isHit());

        $this->clock->sleep(2);
        $this->assertFalse($this->cache->getItem('jita_orders_sell_34')->isHit());
    }

    public function testClearedTypesWithoutAFreshBookAreDeletedAndTheOthersKept(): void
    {
        $this->store->storeOrderBooks(OrderBookStore::SELL_SIDE, [
            self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]],
            self::PYERITE => [['price' => 9.75, 'volume' => 410]],
            self::ISOGEN => [['price' => 71.5, 'volume' => 90]],
        ]);

        $this->store->storeOrderBooks(
            OrderBookStore::SELL_SIDE,
            [self::TRITANIUM => [['price' => 4.0, 'volume' => 800]]],
            [self::TRITANIUM, self::PYERITE, self::MEXALLON],
        );

        $this->assertSame([['price' => 4.0, 'volume' => 800]], $this->cache->getItem('jita_orders_sell_34')->get());
        $this->assertFalse($this->cache->getItem('jita_orders_sell_35')->isHit());
        $this->assertSame([['price' => 71.5, 'volume' => 90]], $this->cache->getItem('jita_orders_sell_37')->get());
    }

    #[Group('issue-1932')]
    public function testClearedTypeStillPresentInALegacyBookCurrentlyReadsBackTheLegacyBookIssue1932(): void
    {
        $this->seed(self::LEGACY_SELL_KEY, [
            self::TRITANIUM => [['price' => 3.5, 'volume' => 900]],
            self::PYERITE => [['price' => 9.0, 'volume' => 310]],
        ]);

        $this->store->storeOrderBooks(
            OrderBookStore::SELL_SIDE,
            [self::PYERITE => [['price' => 9.75, 'volume' => 410]]],
            [self::TRITANIUM, self::PYERITE],
        );

        $this->assertFalse($this->cache->getItem('jita_orders_sell_34')->isHit());
        $this->assertSame(
            [self::TRITANIUM => [['price' => 3.5, 'volume' => 900]], self::PYERITE => [['price' => 9.75, 'volume' => 410]]],
            $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM, self::PYERITE]),
        );
    }

    public function testReadingNoTypeReturnsAnEmptyListWithoutReadingTheCache(): void
    {
        $this->assertSame([], $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, []));
        $this->assertSame(0, $this->cache->readsOf(self::LEGACY_SELL_KEY));
        $this->assertSame(0, $this->cache->readsOf(self::META_KEY));
    }

    public function testAnEmptyCacheReadsNullUntilASyncCompletesThenAnEmptyList(): void
    {
        $this->assertNull($this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM]));

        $this->store->completeSync(0);

        $this->assertSame([], $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM]));
    }

    public function testALegacyBookOfASideMakesAnAbsentTypeEmptyInsteadOfNull(): void
    {
        $this->seed(self::LEGACY_SELL_KEY, [self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]]]);

        $this->assertSame([], $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::PYERITE]));
        $this->assertNull($this->store->readOrderBooks(OrderBookStore::BUY_SIDE, [self::PYERITE]));
    }

    public function testALegacyBookAnswersOnlyForTheTypesWithoutABookOfTheirOwn(): void
    {
        $this->seed(self::LEGACY_SELL_KEY, [
            self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]],
            self::PYERITE => [['price' => 9.75, 'volume' => 410]],
        ]);
        $this->seed('jita_orders_sell_35', [['price' => 9.5, 'volume' => 60]]);

        $books = $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM, self::PYERITE]);

        $this->assertSame([
            self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]],
            self::PYERITE => [['price' => 9.5, 'volume' => 60]],
        ], $books);
    }

    public function testTheLegacyBookIsReadOnlyWhenATypeHasNoBookOfItsOwnAndOnlyOnce(): void
    {
        $this->seed('jita_orders_sell_34', [['price' => 3.875, 'volume' => 1200]]);
        $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM]);
        $this->assertSame(0, $this->cache->readsOf(self::LEGACY_SELL_KEY));

        $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::PYERITE, self::MEXALLON]);

        $this->assertSame(1, $this->cache->readsOf(self::LEGACY_SELL_KEY));
    }

    public function testATypeAlreadyReadIsNotReadAgainAndLaterReadsOnlyLoadTheNewTypes(): void
    {
        $this->seed('jita_orders_sell_34', [['price' => 3.875, 'volume' => 1200]]);
        $this->seed('jita_orders_sell_35', [['price' => 9.75, 'volume' => 410]]);

        $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM]);
        $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM, self::PYERITE]);
        $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::PYERITE, self::TRITANIUM]);

        $this->assertSame(1, $this->cache->readsOf('jita_orders_sell_34'));
        $this->assertSame(1, $this->cache->readsOf('jita_orders_sell_35'));
    }

    public function testATypeAbsentFromTheCacheIsRememberedAsAbsent(): void
    {
        $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::MEXALLON]);
        $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::MEXALLON]);

        $this->assertSame(1, $this->cache->readsOf('jita_orders_sell_36'));
        $this->assertSame(1, $this->cache->readsOf(self::LEGACY_SELL_KEY));
        $this->assertSame(1, $this->cache->readsOf(self::META_KEY));
    }

    public function testResetMakesTheNextReadLoadTheTypeAgain(): void
    {
        $this->seed('jita_orders_sell_34', [['price' => 3.875, 'volume' => 1200]]);
        $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM]);

        $this->store->reset();
        $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM]);

        $this->assertSame(2, $this->cache->readsOf('jita_orders_sell_34'));
    }

    public function testStoringOrderBooksShowsThemToTheNextReadWithoutAReset(): void
    {
        $this->assertNull($this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM]));

        $this->store->storeOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]]]);

        $this->assertSame(
            [self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]]],
            $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM]),
        );
    }

    public function testCompleteSyncDropsTheLegacyBooksAndWritesTheSyncMetaForTwoHours(): void
    {
        $this->seed(self::LEGACY_SELL_KEY, [self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]]]);
        $this->seed(self::LEGACY_BUY_KEY, [self::TRITANIUM => [['price' => 3.375, 'volume' => 5300]]]);
        $before = new \DateTimeImmutable();

        $this->store->completeSync(7);

        $after = new \DateTimeImmutable();
        $this->assertFalse($this->cache->getItem(self::LEGACY_SELL_KEY)->isHit());
        $this->assertFalse($this->cache->getItem(self::LEGACY_BUY_KEY)->isHit());
        $meta = $this->cache->getItem(self::META_KEY)->get();
        $this->assertSame(7, $meta['typeCount']);
        $this->assertGreaterThanOrEqual($before->getTimestamp(), $meta['syncedAt']->getTimestamp());
        $this->assertLessThanOrEqual($after->getTimestamp(), $meta['syncedAt']->getTimestamp());

        $this->clock->sleep(self::TWO_HOURS - 1);
        $this->assertTrue($this->cache->getItem(self::META_KEY)->isHit());

        $this->clock->sleep(2);
        $this->assertFalse($this->cache->getItem(self::META_KEY)->isHit());
    }

    public function testCachedDataExistsOnlyWithTheSyncMetaOrTheLegacySellBook(): void
    {
        $this->assertFalse($this->store->hasCachedData());

        $this->store->storeOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]]]);
        $this->seed(self::LEGACY_BUY_KEY, [self::TRITANIUM => [['price' => 3.375, 'volume' => 5300]]]);
        $this->assertFalse($this->store->hasCachedData());

        $this->seed(self::LEGACY_SELL_KEY, [self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]]]);
        $this->assertTrue($this->store->hasCachedData());

        $synced = new OrderBookStore(new ArrayAdapter());
        $synced->completeSync(0);
        $this->assertTrue($synced->hasCachedData());
    }

    public function testLastSyncTimeIsNullWithoutMetaThenFollowsTheMetaWithoutMemory(): void
    {
        $this->assertNull($this->store->getLastSyncTime());

        $this->seed(self::META_KEY, ['syncedAt' => new \DateTimeImmutable('2026-12-27T08:30:00+00:00'), 'typeCount' => 3]);

        $this->assertSame('2026-12-27T08:30:00+00:00', $this->store->getLastSyncTime()?->format('c'));
    }

    public function testAnOrderBookByKeyIsReadOnceAndAnAbsentKeyIsRememberedAsNull(): void
    {
        $this->seed(self::LEGACY_BUY_KEY, [self::PYERITE => [['price' => 9.5, 'volume' => 60]]]);

        $this->assertSame([self::PYERITE => [['price' => 9.5, 'volume' => 60]]], $this->store->getOrderBook(self::LEGACY_BUY_KEY));
        $this->assertSame([self::PYERITE => [['price' => 9.5, 'volume' => 60]]], $this->store->getOrderBook(self::LEGACY_BUY_KEY));
        $this->assertNull($this->store->getOrderBook(self::LEGACY_SELL_KEY));
        $this->assertNull($this->store->getOrderBook(self::LEGACY_SELL_KEY));

        $this->assertSame(1, $this->cache->readsOf(self::LEGACY_BUY_KEY));
        $this->assertSame(1, $this->cache->readsOf(self::LEGACY_SELL_KEY));
    }

    private function seed(string $key, mixed $value): void
    {
        $item = $this->cache->getItem($key);
        $item->set($value);
        $this->cache->save($item);
        $this->cache->resetReadCounts();
    }
}
