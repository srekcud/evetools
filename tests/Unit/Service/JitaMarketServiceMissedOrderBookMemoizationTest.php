<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\JitaMarketService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(JitaMarketService::class)]
#[Group('issue-1534')]
final class JitaMarketServiceMissedOrderBookMemoizationTest extends TestCase
{
    use CreatesJitaMarketService;

    private const string SELL_ORDER_BOOK_KEY = 'jita_market_prices';
    private const string BUY_ORDER_BOOK_KEY = 'jita_market_buy_prices';
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int JITA_STATION = 60003760;

    private ReadCountingCachePool $marketCache;

    protected function setUp(): void
    {
        $this->marketCache = new ReadCountingCachePool();
    }

    public function testAnOrderBookAbsentFromTheCacheIsReadOnceForTheRequest(): void
    {
        $service = $this->service([]);

        $first = $service->getOrderBook(self::SELL_ORDER_BOOK_KEY);
        $second = $service->getOrderBook(self::SELL_ORDER_BOOK_KEY);

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertSame(1, $this->marketCache->readsOf(self::SELL_ORDER_BOOK_KEY));
    }

    public function testPriceReadsOnAnAbsentOrderBookReadTheCacheOnce(): void
    {
        $service = $this->service([]);

        $this->assertNull($service->getPrice(self::TRITANIUM));
        $this->assertNull($service->getPrice(self::PYERITE));
        $this->assertSame([self::TRITANIUM => null, self::PYERITE => null], $service->getPrices([self::TRITANIUM, self::PYERITE]));

        $this->assertSame(1, $this->marketCache->readsOf(self::SELL_ORDER_BOOK_KEY));
    }

    public function testAbsentSellAndBuyOrderBooksAreEachReadOnce(): void
    {
        $service = $this->service([]);

        $service->getOrderBook(self::SELL_ORDER_BOOK_KEY);
        $service->getOrderBook(self::BUY_ORDER_BOOK_KEY);
        $service->getOrderBook(self::SELL_ORDER_BOOK_KEY);
        $service->getOrderBook(self::BUY_ORDER_BOOK_KEY);

        $this->assertSame(1, $this->marketCache->readsOf(self::SELL_ORDER_BOOK_KEY));
        $this->assertSame(1, $this->marketCache->readsOf(self::BUY_ORDER_BOOK_KEY));
    }

    public function testResetReadsTheAbsentOrderBookAgain(): void
    {
        $service = $this->service([]);
        $service->getOrderBook(self::SELL_ORDER_BOOK_KEY);

        $service->reset();
        $service->getOrderBook(self::SELL_ORDER_BOOK_KEY);
        $service->getOrderBook(self::SELL_ORDER_BOOK_KEY);

        $this->assertSame(2, $this->marketCache->readsOf(self::SELL_ORDER_BOOK_KEY));
    }

    public function testSeesAnOrderBookStoredInTheCacheAfterReset(): void
    {
        $service = $this->service([]);
        $this->assertNull($service->getOrderBook(self::SELL_ORDER_BOOK_KEY));
        $this->store(self::SELL_ORDER_BOOK_KEY, [self::TRITANIUM => [['price' => 5.5, 'volume' => 10]]]);

        $service->reset();

        $this->assertSame([self::TRITANIUM => [['price' => 5.5, 'volume' => 10]]], $service->getOrderBook(self::SELL_ORDER_BOOK_KEY));
        $this->assertSame(5.5, $service->getPrice(self::TRITANIUM));
    }

    public function testAbsentOrderBookRememberedBeforeARefreshOfTypesDoesNotHideTheFreshOrderBook(): void
    {
        $service = $this->service([
            ['order_id' => 1, 'type_id' => self::PYERITE, 'price' => 11.75, 'volume_remain' => 70, 'is_buy_order' => false, 'location_id' => self::JITA_STATION],
        ]);
        $this->assertNull($service->getPrice(self::PYERITE));
        $this->assertNull($service->getOrderBook(self::SELL_ORDER_BOOK_KEY));

        $service->refreshPricesForTypes([self::PYERITE]);

        $this->assertSame(11.75, $service->getPrice(self::PYERITE));
    }

    private function service(array $esiOrders): JitaMarketService
    {
        return $this->createJitaMarketService(
            new MockHttpClient(static fn (): MockResponse => new MockResponse((string) json_encode($esiOrders), ['http_code' => 200, 'response_headers' => ['Content-Type' => 'application/json']])),
            'https://esi.evetech.net/latest',
            $this->marketCache,
        );
    }

    private function store(string $key, array $orderBook): void
    {
        $item = $this->marketCache->getItem($key);
        $item->set($orderBook);
        $this->marketCache->save($item);
        $this->marketCache->resetReadCounts();
    }
}
