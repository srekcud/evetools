<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Constant\EveConstants;
use App\Service\JitaMarketService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\CacheItem;
use Symfony\Component\Clock\MockClock;

#[CoversClass(JitaMarketService::class)]
#[Group('issue-1730')]
final class JitaMarketServiceOrderBooksPerTypeTest extends TestCase
{
    use SimulatesJitaMarketEsi;

    private const int JITA_STATION = EveConstants::JITA_STATION_ID;

    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int MEXALLON = 36;
    private const int ISOGEN = 37;
    private const int NOCXIUM = 38;

    private const string LEGACY_SELL_ORDER_BOOK_KEY = 'jita_market_prices';
    private const string LEGACY_BUY_ORDER_BOOK_KEY = 'jita_market_buy_prices';
    private const string SYNC_META_KEY = 'jita_market_meta';
    private const int ORDER_BOOK_CACHE_SECONDS = 7200;

    private MockClock $clock;
    private ReadCountingCachePool $marketCache;

    protected function setUp(): void
    {
        $this->requestedEsiUrls = [];
        $this->clock = new MockClock();
        $this->marketCache = new ReadCountingCachePool(new ArrayAdapter(clock: $this->clock));
    }

    public function testPriceOfATypeIsTheBestOrderOfItsOwnSellOrderBook(): void
    {
        $this->seed($this->sellKey(self::TRITANIUM), [['price' => 4.5, 'volume' => 1000], ['price' => 4.7, 'volume' => 500]]);
        $this->seed($this->sellKey(self::PYERITE), [['price' => 10.25, 'volume' => 300]]);
        $service = $this->createService();

        $this->assertSame(4.5, $service->getPrice(self::TRITANIUM));
        $this->assertSame(
            [self::TRITANIUM => 4.5, self::PYERITE => 10.25, self::MEXALLON => null],
            $service->getPrices([self::TRITANIUM, self::PYERITE, self::MEXALLON]),
        );
        $this->assertSame(
            [['price' => 4.5, 'volume' => 1000], ['price' => 4.7, 'volume' => 500]],
            $service->getSellOrders(self::TRITANIUM),
        );
        $this->assertSame([], $service->getSellOrders(self::MEXALLON));
    }

    public function testBuyPricesAndBuyOrdersAreReadFromTheBuyOrderBookOfEachType(): void
    {
        $this->seed($this->buyKey(self::TRITANIUM), [['price' => 4.0, 'volume' => 800]]);
        $this->seed($this->buyKey(self::PYERITE), [['price' => 9.25, 'volume' => 300], ['price' => 9.0, 'volume' => 100]]);
        $service = $this->createService();

        $this->assertSame(
            [self::TRITANIUM => 4.0, self::PYERITE => 9.25, self::MEXALLON => null],
            $service->getBuyPrices([self::TRITANIUM, self::PYERITE, self::MEXALLON]),
        );
        $this->assertSame([['price' => 9.25, 'volume' => 300], ['price' => 9.0, 'volume' => 100]], $service->getBuyOrders(self::PYERITE));
        $this->assertSame([], $service->getBuyOrders(self::MEXALLON));
    }

    public function testSellAndBuyOrderBooksOfTheSameTypeAreKeptApart(): void
    {
        $this->seed($this->sellKey(self::ISOGEN), [['price' => 61.5, 'volume' => 90]]);
        $this->seed($this->buyKey(self::ISOGEN), [['price' => 47.125, 'volume' => 120]]);
        $service = $this->createService();

        $this->assertSame(61.5, $service->getPrice(self::ISOGEN));
        $this->assertSame([self::ISOGEN => 47.125], $service->getBuyPrices([self::ISOGEN]));
    }

    public function testWeightedPricesStackTheOrdersOfTheTypeOwnOrderBook(): void
    {
        $this->seed($this->sellKey(self::PYERITE), [['price' => 10.25, 'volume' => 300], ['price' => 10.5, 'volume' => 200]]);
        $this->seed($this->buyKey(self::TRITANIUM), [['price' => 4.0, 'volume' => 800], ['price' => 3.5, 'volume' => 400]]);
        $service = $this->createService();

        $this->assertSame(
            ['weightedPrice' => 4125.0 / 400, 'coverage' => 1.0, 'ordersUsed' => 2],
            $service->getWeightedSellPrice(self::PYERITE, 400),
        );
        $this->assertSame(
            [self::PYERITE => ['weightedPrice' => 4125.0 / 400, 'coverage' => 1.0, 'ordersUsed' => 2], self::MEXALLON => null],
            $service->getWeightedSellPrices([self::PYERITE => 400, self::MEXALLON => 10]),
        );
        $this->assertSame(
            [self::TRITANIUM => ['weightedPrice' => 3.9, 'coverage' => 1.0, 'ordersUsed' => 2]],
            $service->getWeightedBuyPrices([self::TRITANIUM => 1000]),
        );
    }

    public function testCheapestPercentilePriceIsComputedFromTheTypeOwnSellOrderBookWithoutCallingEsi(): void
    {
        $this->seed($this->sellKey(self::NOCXIUM), [['price' => 20.0, 'volume' => 100], ['price' => 30.0, 'volume' => 100]]);
        $service = $this->createService();

        $this->assertSame([self::NOCXIUM => 20.0], $service->getCheapestPercentilePrices([self::NOCXIUM], 0.5));
        $this->assertSame([], $this->requestedEsiUrls);
    }

    public function testEveryReadReturnsNullWhenNoOrderBookExistsAnywhere(): void
    {
        $service = $this->createService();

        $this->assertNull($service->getPrice(self::TRITANIUM));
        $this->assertSame([self::TRITANIUM => null, self::PYERITE => null], $service->getPrices([self::TRITANIUM, self::PYERITE]));
        $this->assertSame([self::TRITANIUM => null], $service->getBuyPrices([self::TRITANIUM]));
        $this->assertNull($service->getWeightedSellPrice(self::TRITANIUM, 10));
        $this->assertSame([self::TRITANIUM => null], $service->getWeightedSellPrices([self::TRITANIUM => 10]));
        $this->assertSame([self::TRITANIUM => null], $service->getWeightedBuyPrices([self::TRITANIUM => 10]));
    }

    public function testTypeAbsentFromTheCacheHasNoWeightedPriceOnceTheSyncMetaExists(): void
    {
        $this->seed(self::SYNC_META_KEY, ['syncedAt' => new \DateTimeImmutable('2026-01-15 10:00:00'), 'typeCount' => 1]);
        $this->seed($this->sellKey(self::PYERITE), [['price' => 10.25, 'volume' => 300]]);
        $service = $this->createService();

        $this->assertNull($service->getWeightedSellPrice(self::TRITANIUM, 10));
        $this->assertSame([self::TRITANIUM => null, self::PYERITE => ['weightedPrice' => 10.25, 'coverage' => 1.0, 'ordersUsed' => 1]], $service->getWeightedSellPrices([self::TRITANIUM => 10, self::PYERITE => 300]));
        $this->assertNull($service->getPrice(self::TRITANIUM));
        $this->assertSame(10.25, $service->getPrice(self::PYERITE));
        $this->assertSame([], $service->getBuyOrders(self::TRITANIUM));
    }

    public function testTypeWithoutOrderBookOfItsOwnIsReadFromTheLegacySellOrderBook(): void
    {
        $this->seed(self::LEGACY_SELL_ORDER_BOOK_KEY, [self::TRITANIUM => [['price' => 4.5, 'volume' => 100]]]);
        $service = $this->createService();

        $this->assertSame(4.5, $service->getPrice(self::TRITANIUM));
        $this->assertSame([self::TRITANIUM => 4.5, self::PYERITE => null], $service->getPrices([self::TRITANIUM, self::PYERITE]));
    }

    public function testTypeWithoutOrderBookOfItsOwnIsReadFromTheLegacyBuyOrderBook(): void
    {
        $this->seed(self::LEGACY_BUY_ORDER_BOOK_KEY, [self::PYERITE => [['price' => 9.25, 'volume' => 300]]]);
        $service = $this->createService();

        $this->assertSame([self::PYERITE => 9.25, self::TRITANIUM => null], $service->getBuyPrices([self::PYERITE, self::TRITANIUM]));
        $this->assertSame([['price' => 9.25, 'volume' => 300]], $service->getBuyOrders(self::PYERITE));
    }

    public function testOrderBookOfTheTypeOverridesTheLegacyOrderBook(): void
    {
        $this->seed(self::LEGACY_SELL_ORDER_BOOK_KEY, [
            self::TRITANIUM => [['price' => 4.5, 'volume' => 100]],
            self::PYERITE => [['price' => 10.0, 'volume' => 20]],
        ]);
        $this->seed($this->sellKey(self::TRITANIUM), [['price' => 3.9, 'volume' => 50]]);
        $service = $this->createService();

        $this->assertSame(3.9, $service->getPrice(self::TRITANIUM));
        $this->assertSame([self::TRITANIUM => 3.9, self::PYERITE => 10.0], $service->getPrices([self::TRITANIUM, self::PYERITE]));
    }

    public function testTheLegacyBuyOrderBookNeverAnswersForASellRead(): void
    {
        $this->seed(self::LEGACY_BUY_ORDER_BOOK_KEY, [self::TRITANIUM => [['price' => 4.0, 'volume' => 800]]]);
        $service = $this->createService();

        $this->assertNull($service->getPrice(self::TRITANIUM));
    }

    public function testLegacyOrderBookIsNotReadWhenEveryRequestedTypeHasItsOwnOrderBook(): void
    {
        $this->seed($this->sellKey(self::TRITANIUM), [['price' => 3.9, 'volume' => 50]]);
        $this->seed($this->sellKey(self::PYERITE), [['price' => 10.25, 'volume' => 300]]);
        $service = $this->createService();

        $service->getPrices([self::TRITANIUM, self::PYERITE]);

        $this->assertSame(0, $this->marketCache->readsOf(self::LEGACY_SELL_ORDER_BOOK_KEY));
    }

    public function testLegacyOrderBookStaysReadableThroughTheOrderBookAccessor(): void
    {
        $this->seed(self::LEGACY_SELL_ORDER_BOOK_KEY, [self::TRITANIUM => [['price' => 4.5, 'volume' => 100]]]);
        $service = $this->createService();

        $this->assertSame([self::TRITANIUM => [['price' => 4.5, 'volume' => 100]]], $service->getOrderBook(self::LEGACY_SELL_ORDER_BOOK_KEY));
        $this->assertNull($service->getOrderBook(self::LEGACY_BUY_ORDER_BOOK_KEY));
    }

    public function testAllRequestedTypesOfASideAreReadInOneGroupedCacheCall(): void
    {
        $recordingCache = new class(clock: $this->clock) extends ArrayAdapter {
            public array $singleReads = [];
            public array $groupedReads = [];

            public function getItem(mixed $key): CacheItem
            {
                $this->singleReads[] = $key;

                return parent::getItem($key);
            }

            public function getItems(array $keys = []): iterable
            {
                $this->groupedReads[] = array_values($keys);

                return parent::getItems($keys);
            }
        };
        foreach ([self::TRITANIUM => 4.5, self::PYERITE => 10.25, self::MEXALLON => 58.75] as $typeId => $price) {
            $item = $recordingCache->getItem($this->sellKey($typeId));
            $item->set([['price' => $price, 'volume' => 100]]);
            $recordingCache->save($item);
        }
        $recordingCache->singleReads = [];
        $service = $this->createJitaMarketServiceOnSimulatedEsi([], $recordingCache, $this->industryMaterialsConnection([]));

        $prices = $service->getPrices([self::TRITANIUM, self::PYERITE, self::MEXALLON]);

        $this->assertSame([self::TRITANIUM => 4.5, self::PYERITE => 10.25, self::MEXALLON => 58.75], $prices);
        $this->assertCount(1, $recordingCache->groupedReads);
        $this->assertEqualsCanonicalizing(
            [$this->sellKey(self::TRITANIUM), $this->sellKey(self::PYERITE), $this->sellKey(self::MEXALLON)],
            $recordingCache->groupedReads[0],
        );
        $this->assertSame([], array_values(array_filter($recordingCache->singleReads, static fn (string $key): bool => str_starts_with($key, 'jita_orders_'))));
    }

    public function testATypeAlreadyReadIsNotReadAgainByTheNextPriceRead(): void
    {
        $this->seed($this->sellKey(self::TRITANIUM), [['price' => 4.5, 'volume' => 100]]);
        $this->seed($this->sellKey(self::PYERITE), [['price' => 10.25, 'volume' => 300]]);
        $service = $this->createService();

        $service->getPrices([self::TRITANIUM, self::PYERITE, self::MEXALLON]);
        $service->getPrice(self::TRITANIUM);
        $service->getSellOrders(self::PYERITE);
        $service->getWeightedSellPrice(self::MEXALLON, 10);

        $this->assertSame(1, $this->marketCache->readsOf($this->sellKey(self::TRITANIUM)));
        $this->assertSame(1, $this->marketCache->readsOf($this->sellKey(self::PYERITE)));
        $this->assertSame(1, $this->marketCache->readsOf($this->sellKey(self::MEXALLON)));
    }

    public function testOnlyTheTypesNotReadYetAreReadByALaterPriceRead(): void
    {
        $this->seed($this->sellKey(self::TRITANIUM), [['price' => 4.5, 'volume' => 100]]);
        $this->seed($this->sellKey(self::PYERITE), [['price' => 10.25, 'volume' => 300]]);
        $service = $this->createService();

        $service->getPrice(self::TRITANIUM);
        $prices = $service->getPrices([self::TRITANIUM, self::PYERITE]);

        $this->assertSame([self::TRITANIUM => 4.5, self::PYERITE => 10.25], $prices);
        $this->assertSame(1, $this->marketCache->readsOf($this->sellKey(self::TRITANIUM)));
        $this->assertSame(1, $this->marketCache->readsOf($this->sellKey(self::PYERITE)));
    }

    public function testATypeRequestedTwiceInTheSameReadIsReadOnce(): void
    {
        $this->seed($this->sellKey(self::TRITANIUM), [['price' => 4.5, 'volume' => 100]]);
        $service = $this->createService();

        $service->getPrices([self::TRITANIUM, self::TRITANIUM]);

        $this->assertSame(1, $this->marketCache->readsOf($this->sellKey(self::TRITANIUM)));
    }

    public function testATypeAbsentFromTheCacheIsReadOnlyOnce(): void
    {
        $service = $this->createService();

        $this->assertNull($service->getPrice(self::NOCXIUM));
        $this->assertNull($service->getPrice(self::NOCXIUM));
        $this->assertSame([self::NOCXIUM => null], $service->getPrices([self::NOCXIUM]));

        $this->assertSame(1, $this->marketCache->readsOf($this->sellKey(self::NOCXIUM)));
    }

    public function testBuyReadsDoNotReadTheSellOrderBooksOfTheTypes(): void
    {
        $this->seed($this->buyKey(self::TRITANIUM), [['price' => 4.0, 'volume' => 800]]);
        $service = $this->createService();

        $service->getBuyPrices([self::TRITANIUM]);
        $service->getBuyOrders(self::TRITANIUM);

        $this->assertSame(1, $this->marketCache->readsOf($this->buyKey(self::TRITANIUM)));
        $this->assertSame(0, $this->marketCache->readsOf($this->sellKey(self::TRITANIUM)));
    }

    public function testReadingNoTypeDoesNotCallTheCache(): void
    {
        $service = $this->createService();

        $this->assertSame([], $service->getPrices([]));
        $this->assertSame([], $service->getBuyPrices([]));
        $this->assertSame([], $service->getWeightedSellPrices([]));
        $this->assertSame([], $service->getWeightedBuyPrices([]));

        $this->assertSame(0, $this->marketCache->readsOf(self::LEGACY_SELL_ORDER_BOOK_KEY));
        $this->assertSame(0, $this->marketCache->readsOf(self::LEGACY_BUY_ORDER_BOOK_KEY));
    }

    public function testResetMakesTheNextReadLoadTheOrderBookOfTheTypeAgain(): void
    {
        $this->seed($this->sellKey(self::TRITANIUM), [['price' => 4.5, 'volume' => 100]]);
        $service = $this->createService();
        $service->getPrice(self::TRITANIUM);

        $service->reset();
        $service->getPrice(self::TRITANIUM);
        $service->getPrice(self::TRITANIUM);

        $this->assertSame(2, $this->marketCache->readsOf($this->sellKey(self::TRITANIUM)));
    }

    public function testResetShowsAnOrderBookStoredAfterAnAbsentRead(): void
    {
        $service = $this->createService();
        $this->assertNull($service->getPrice(self::TRITANIUM));
        $this->seed($this->sellKey(self::TRITANIUM), [['price' => 5.5, 'volume' => 10]]);

        $service->reset();

        $this->assertSame(5.5, $service->getPrice(self::TRITANIUM));
    }

    public function testSyncWritesOneOrderBookPerTypeAndPerSideAndNothingForASideWithoutOrders(): void
    {
        $service = $this->createSyncService([self::TRITANIUM, self::PYERITE, self::MEXALLON]);

        $result = $service->syncJitaMarket();

        $this->assertTrue($result['success']);
        $this->assertSame(
            [['price' => 3.875, 'volume' => 1200], ['price' => 4.125, 'volume' => 650]],
            $this->marketCache->getItem($this->sellKey(self::TRITANIUM))->get(),
        );
        $this->assertSame(
            [['price' => 3.375, 'volume' => 5300], ['price' => 3.25, 'volume' => 800]],
            $this->marketCache->getItem($this->buyKey(self::TRITANIUM))->get(),
        );
        $this->assertSame(
            [['price' => 9.75, 'volume' => 410], ['price' => 10.0625, 'volume' => 275]],
            $this->marketCache->getItem($this->sellKey(self::PYERITE))->get(),
        );
        $this->assertSame(
            [['price' => 47.125, 'volume' => 120]],
            $this->marketCache->getItem($this->buyKey(self::MEXALLON))->get(),
        );
        $this->assertFalse($this->marketCache->getItem($this->buyKey(self::PYERITE))->isHit());
        $this->assertFalse($this->marketCache->getItem($this->sellKey(self::MEXALLON))->isHit());
    }

    public function testSyncOrderBooksOfTheTypesExpireAfterTwoHours(): void
    {
        $service = $this->createSyncService([self::TRITANIUM, self::PYERITE, self::MEXALLON]);

        $service->syncJitaMarket();

        $this->clock->sleep(self::ORDER_BOOK_CACHE_SECONDS - 1);
        $this->assertTrue($this->marketCache->getItem($this->sellKey(self::TRITANIUM))->isHit());
        $this->assertTrue($this->marketCache->getItem($this->buyKey(self::TRITANIUM))->isHit());
        $this->assertTrue($this->marketCache->getItem($this->sellKey(self::PYERITE))->isHit());
        $this->assertTrue($this->marketCache->getItem($this->buyKey(self::MEXALLON))->isHit());
        $this->assertTrue($this->marketCache->getItem(self::SYNC_META_KEY)->isHit());

        $this->clock->sleep(2);
        $this->assertFalse($this->marketCache->getItem($this->sellKey(self::TRITANIUM))->isHit());
        $this->assertFalse($this->marketCache->getItem($this->buyKey(self::TRITANIUM))->isHit());
        $this->assertFalse($this->marketCache->getItem($this->sellKey(self::PYERITE))->isHit());
        $this->assertFalse($this->marketCache->getItem($this->buyKey(self::MEXALLON))->isHit());
        $this->assertFalse($this->marketCache->getItem(self::SYNC_META_KEY)->isHit());
    }

    public function testSyncDeletesTheOrderBookOfASideWhereTheTypeHasNoOrderAnymore(): void
    {
        $this->seed($this->buyKey(self::PYERITE), [['price' => 8.5, 'volume' => 1500]]);
        $this->seed($this->sellKey(self::MEXALLON), [['price' => 58.75, 'volume' => 93]]);
        $this->seed($this->sellKey(self::PYERITE), [['price' => 9.5, 'volume' => 640]]);
        $service = $this->createSyncService([self::TRITANIUM, self::PYERITE, self::MEXALLON]);

        $service->syncJitaMarket();

        $this->assertFalse($this->marketCache->getItem($this->buyKey(self::PYERITE))->isHit());
        $this->assertFalse($this->marketCache->getItem($this->sellKey(self::MEXALLON))->isHit());
        $this->assertSame([['price' => 9.75, 'volume' => 410], ['price' => 10.0625, 'volume' => 275]], $this->marketCache->getItem($this->sellKey(self::PYERITE))->get());
        $this->assertSame([self::PYERITE => 9.75], $service->getPrices([self::PYERITE]));
        $this->assertSame([self::PYERITE => null], $service->getBuyPrices([self::PYERITE]));
    }

    public function testSyncDeletesTheOrderBooksOfATypeWhoseOrdersFailed(): void
    {
        $this->seed($this->sellKey(self::PYERITE), [['price' => 9.5, 'volume' => 640]]);
        $this->seed($this->buyKey(self::PYERITE), [['price' => 8.5, 'volume' => 1500]]);
        $service = $this->createJitaMarketServiceOnSimulatedEsi([
            $this->theForgeOrdersRoute(self::TRITANIUM) => [$this->tritaniumOrders()],
            $this->theForgeOrdersRoute(self::PYERITE) => [$this->esiServiceUnavailable()],
        ], $this->marketCache, $this->industryMaterialsConnection([self::TRITANIUM, self::PYERITE]));

        $result = $service->syncJitaMarket();

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['typeCount']);
        $this->assertTrue($this->marketCache->getItem($this->sellKey(self::TRITANIUM))->isHit());
        $this->assertFalse($this->marketCache->getItem($this->sellKey(self::PYERITE))->isHit());
        $this->assertFalse($this->marketCache->getItem($this->buyKey(self::PYERITE))->isHit());
    }

    public function testSyncDeletesTheLegacyOrderBooks(): void
    {
        $this->seed(self::LEGACY_SELL_ORDER_BOOK_KEY, [self::ISOGEN => [['price' => 61.5, 'volume' => 90]]]);
        $this->seed(self::LEGACY_BUY_ORDER_BOOK_KEY, [self::ISOGEN => [['price' => 47.0, 'volume' => 12]]]);
        $service = $this->createSyncService([self::TRITANIUM]);

        $service->syncJitaMarket();

        $this->assertFalse($this->marketCache->getItem(self::LEGACY_SELL_ORDER_BOOK_KEY)->isHit());
        $this->assertFalse($this->marketCache->getItem(self::LEGACY_BUY_ORDER_BOOK_KEY)->isHit());
        $this->assertNull($service->getPrice(self::ISOGEN));
        $this->assertSame(3.875, $service->getPrice(self::TRITANIUM));
    }

    public function testSyncWritesTheSyncMetaWithTheNumberOfTypesHavingASellOrderBook(): void
    {
        $service = $this->createSyncService([self::TRITANIUM, self::PYERITE, self::MEXALLON]);
        $syncStartedAt = new \DateTimeImmutable();

        $service->syncJitaMarket();

        $this->assertSame(2, $this->marketCache->getItem(self::SYNC_META_KEY)->get()['typeCount']);
        $syncedAt = $service->getLastSyncTime();
        $this->assertNotNull($syncedAt);
        $this->assertGreaterThanOrEqual($syncStartedAt, $syncedAt);
        $this->assertTrue($service->hasCachedData());
    }

    public function testRefreshWritesOnlyTheOrderBooksOfTheTypesThatHaveOrders(): void
    {
        $service = $this->createSyncService([]);

        $result = $service->refreshPricesForTypes([self::TRITANIUM, self::PYERITE, self::MEXALLON]);

        $this->assertTrue($result['success']);
        $this->assertSame(3, $result['typeCount']);
        $this->assertSame(
            [['price' => 3.875, 'volume' => 1200], ['price' => 4.125, 'volume' => 650]],
            $this->marketCache->getItem($this->sellKey(self::TRITANIUM))->get(),
        );
        $this->assertSame(
            [['price' => 3.375, 'volume' => 5300], ['price' => 3.25, 'volume' => 800]],
            $this->marketCache->getItem($this->buyKey(self::TRITANIUM))->get(),
        );
        $this->assertSame(
            [['price' => 9.75, 'volume' => 410], ['price' => 10.0625, 'volume' => 275]],
            $this->marketCache->getItem($this->sellKey(self::PYERITE))->get(),
        );
        $this->assertSame([['price' => 47.125, 'volume' => 120]], $this->marketCache->getItem($this->buyKey(self::MEXALLON))->get());
        $this->assertFalse($this->marketCache->getItem($this->buyKey(self::PYERITE))->isHit());
        $this->assertFalse($this->marketCache->getItem($this->sellKey(self::MEXALLON))->isHit());
    }

    public function testRefreshDeletesNothingAndLeavesTheOtherTypesAndTheLegacyOrderBooksUntouched(): void
    {
        $legacySellOrderBook = [self::ISOGEN => [['price' => 61.5, 'volume' => 90]]];
        $legacyBuyOrderBook = [self::ISOGEN => [['price' => 47.0, 'volume' => 12]]];
        $this->seed(self::LEGACY_SELL_ORDER_BOOK_KEY, $legacySellOrderBook);
        $this->seed(self::LEGACY_BUY_ORDER_BOOK_KEY, $legacyBuyOrderBook);
        $this->seed($this->buyKey(self::PYERITE), [['price' => 8.5, 'volume' => 1500]]);
        $this->seed($this->sellKey(self::NOCXIUM), [['price' => 120.0, 'volume' => 7]]);
        $service = $this->createSyncService([]);

        $service->refreshPricesForTypes([self::PYERITE]);

        $this->assertSame([['price' => 9.75, 'volume' => 410], ['price' => 10.0625, 'volume' => 275]], $this->marketCache->getItem($this->sellKey(self::PYERITE))->get());
        $this->assertSame([['price' => 8.5, 'volume' => 1500]], $this->marketCache->getItem($this->buyKey(self::PYERITE))->get());
        $this->assertSame([['price' => 120.0, 'volume' => 7]], $this->marketCache->getItem($this->sellKey(self::NOCXIUM))->get());
        $this->assertSame($legacySellOrderBook, $this->marketCache->getItem(self::LEGACY_SELL_ORDER_BOOK_KEY)->get());
        $this->assertSame($legacyBuyOrderBook, $this->marketCache->getItem(self::LEGACY_BUY_ORDER_BOOK_KEY)->get());
    }

    public function testRefreshAloneDoesNotMakeTheOrderBooksCountAsCachedData(): void
    {
        $service = $this->createSyncService([]);

        $service->refreshPricesForTypes([self::TRITANIUM]);

        $this->assertFalse($service->hasCachedData());
        $this->assertNull($service->getLastSyncTime());
        $this->assertSame(3.875, $service->getPrice(self::TRITANIUM));
    }

    public function testCachedDataExistsWhenTheSyncMetaExists(): void
    {
        $this->seed(self::SYNC_META_KEY, ['syncedAt' => new \DateTimeImmutable('2026-01-15 10:00:00'), 'typeCount' => 4]);
        $service = $this->createService();

        $this->assertTrue($service->hasCachedData());
    }

    public function testCachedDataExistsWhenTheLegacySellOrderBookExists(): void
    {
        $this->seed(self::LEGACY_SELL_ORDER_BOOK_KEY, [self::TRITANIUM => [['price' => 4.5, 'volume' => 100]]]);
        $service = $this->createService();

        $this->assertTrue($service->hasCachedData());
    }

    public function testNoCachedDataWhenOnlyOrderBooksOfTypesExist(): void
    {
        $this->seed($this->sellKey(self::TRITANIUM), [['price' => 4.5, 'volume' => 100]]);
        $this->seed($this->buyKey(self::TRITANIUM), [['price' => 4.0, 'volume' => 800]]);
        $service = $this->createService();

        $this->assertFalse($service->hasCachedData());
    }

    public function testNoCachedDataWhenNothingIsCached(): void
    {
        $this->assertFalse($this->createService()->hasCachedData());
    }

    private function createService(): JitaMarketService
    {
        return $this->createSyncService([]);
    }

    private function createSyncService(array $industryMaterialTypeIds): JitaMarketService
    {
        return $this->createJitaMarketServiceOnSimulatedEsi([
            $this->theForgeOrdersRoute(self::TRITANIUM) => [$this->tritaniumOrders()],
            $this->theForgeOrdersRoute(self::PYERITE) => [$this->pyeriteOrders()],
            $this->theForgeOrdersRoute(self::MEXALLON) => [$this->mexallonOrders()],
        ], $this->marketCache, $this->industryMaterialsConnection($industryMaterialTypeIds));
    }

    private function sellKey(int $typeId): string
    {
        return 'jita_orders_sell_' . $typeId;
    }

    private function buyKey(int $typeId): string
    {
        return 'jita_orders_buy_' . $typeId;
    }

    private function seed(string $key, mixed $value): void
    {
        $cacheItem = $this->marketCache->getItem($key);
        $cacheItem->set($value);
        $this->marketCache->save($cacheItem);
        $this->marketCache->resetReadCounts();
    }

    private function tritaniumOrders(): array
    {
        return [
            $this->esiSellOrder(self::TRITANIUM, 4.125, 650, self::JITA_STATION),
            $this->esiBuyOrder(self::TRITANIUM, 3.25, 800, self::JITA_STATION),
            $this->esiSellOrder(self::TRITANIUM, 3.875, 1200, self::JITA_STATION),
            $this->esiBuyOrder(self::TRITANIUM, 3.375, 5300, self::JITA_STATION),
        ];
    }

    private function pyeriteOrders(): array
    {
        return [
            $this->esiSellOrder(self::PYERITE, 10.0625, 275, self::JITA_STATION),
            $this->esiSellOrder(self::PYERITE, 9.75, 410, self::JITA_STATION),
        ];
    }

    private function mexallonOrders(): array
    {
        return [
            $this->esiBuyOrder(self::MEXALLON, 47.125, 120, self::JITA_STATION),
        ];
    }
}
