<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Market;

use App\Constant\EveConstants;
use App\Service\ESI\EsiClient;
use App\Service\Market\JitaOrderBookSync;
use App\Service\Market\JitaPriceReader;
use App\Service\Market\MarketSyncTypeSelection;
use App\Service\Market\OrderBookPricing;
use App\Service\Market\OrderBookStore;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(JitaPriceReader::class)]
final class JitaPriceReaderTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int MEXALLON = 36;
    private const int FIVE_MINUTES = 300;

    private MockClock $clock;
    private ArrayAdapter $cache;
    private OrderBookStore $store;
    private array $requestedBatches = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock();
        $this->cache = new ArrayAdapter(clock: $this->clock);
        $this->store = new OrderBookStore($this->cache);
        $this->requestedBatches = [];
    }

    public function testWeightedSellPriceStacksTheStoredOrderBookWithoutCallingEsi(): void
    {
        $this->store->storeOrderBooks(OrderBookStore::SELL_SIDE, [
            self::TRITANIUM => [['price' => 3.875, 'volume' => 1200], ['price' => 4.125, 'volume' => 650]],
        ]);

        $weighted = $this->readerOverEsiSellPrices([])->getWeightedSellPrice(self::TRITANIUM, 1500);

        $this->assertSame(['weightedPrice' => 3.925, 'coverage' => 1.0, 'ordersUsed' => 2], $weighted);
        $this->assertSame([], $this->requestedBatches);
    }

    public function testTypesAbsentFromTheStoreAreFetchedOnDemandTenAtATimeAndCachedForFiveMinutes(): void
    {
        $typeIds = range(1000, 1010);
        $reader = $this->readerOverEsiSellPrices(array_combine($typeIds, array_map(static fn (int $typeId): float => $typeId + 0.25, $typeIds)));

        $prices = $reader->getPricesWithFallback($typeIds);

        $this->assertSame(array_combine($typeIds, array_map(static fn (int $typeId): float => $typeId + 0.25, $typeIds)), $prices);
        $this->assertSame([10, 1], array_map('count', $this->requestedBatches));
        $this->clock->sleep(self::FIVE_MINUTES - 1);
        $this->assertTrue($this->cache->getItem('jita_ondemand_1000')->isHit());
        $this->clock->sleep(2);
        $this->assertFalse($this->cache->getItem('jita_ondemand_1000')->isHit());
    }

    public function testCheapestPercentilePriceDefaultsToTheFivePercentOfTheStoredSellBook(): void
    {
        $this->store->storeOrderBooks(OrderBookStore::SELL_SIDE, [
            self::PYERITE => [['price' => 10.0, 'volume' => 20], ['price' => 30.0, 'volume' => 20]],
        ]);
        $reader = $this->readerOverEsiSellPrices([]);

        $this->assertSame([self::PYERITE => 10.0], $reader->getCheapestPercentilePrices([self::PYERITE]));
        $this->assertSame(
            $reader->getCheapestPercentilePrices([self::PYERITE], OrderBookPricing::CHEAPEST_PERCENTILE),
            $reader->getCheapestPercentilePrices([self::PYERITE]),
        );
        $this->assertSame([self::PYERITE => 20.0], $reader->getCheapestPercentilePrices([self::PYERITE], 1.0));
    }

    public function testBestBuyPercentilePriceIsTheVolumeWeightedPriceOfTheBestFivePercentOfTheStoredBuyBook(): void
    {
        $this->store->storeOrderBooks(OrderBookStore::BUY_SIDE, [
            self::PYERITE => [['price' => 9.0, 'volume' => 20], ['price' => 5.0, 'volume' => 80]],
        ]);
        $reader = $this->readerOverEsiSellPrices([]);

        $this->assertSame([self::PYERITE => 9.0], $reader->getBestBuyPercentilePrices([self::PYERITE]));
        $this->assertSame([self::PYERITE => 6.6], $reader->getBestBuyPercentilePrices([self::PYERITE], 0.5));
        $this->assertSame([], $this->requestedBatches);
    }

    public function testBestBuyPercentilePriceFetchesTheBuyBookOfATypeAbsentFromTheStoreAndIgnoresTheSellOrders(): void
    {
        $reader = $this->readerOverEsiOrders([
            self::TRITANIUM => [$this->esiOrder(10.0, 500, false), $this->esiOrder(9.0, 300, true), $this->esiOrder(8.0, 300, true)],
        ]);

        $this->assertSame([self::TRITANIUM => 9.0], $reader->getBestBuyPercentilePrices([self::TRITANIUM]));
        $this->assertCount(1, $this->requestedBatches);
    }

    public function testBestBuyPercentilePriceIsNullForATypeWithoutBuyOrders(): void
    {
        $reader = $this->readerOverEsiOrders([
            self::TRITANIUM => [$this->esiOrder(10.0, 500, false)],
        ]);

        $this->assertSame([self::TRITANIUM => null], $reader->getBestBuyPercentilePrices([self::TRITANIUM]));
    }

    public function testStoredBooksOfBothSidesAreReadFromTheirOwnSide(): void
    {
        $this->store->storeOrderBooks(OrderBookStore::SELL_SIDE, [
            self::TRITANIUM => [['price' => 10.0, 'volume' => 500], ['price' => 10.5, 'volume' => 250]],
        ]);
        $this->store->storeOrderBooks(OrderBookStore::BUY_SIDE, [
            self::TRITANIUM => [['price' => 9.0, 'volume' => 300], ['price' => 8.5, 'volume' => 120]],
        ]);
        $reader = $this->readerOverEsiSellPrices([]);

        $this->assertSame(10.0, $reader->getPrice(self::TRITANIUM));
        $this->assertSame([self::TRITANIUM => 10.0], $reader->getPrices([self::TRITANIUM]));
        $this->assertSame([self::TRITANIUM => 9.0], $reader->getBuyPrices([self::TRITANIUM]));
        $this->assertSame([['price' => 10.0, 'volume' => 500], ['price' => 10.5, 'volume' => 250]], $reader->getSellOrders(self::TRITANIUM));
        $this->assertSame([['price' => 9.0, 'volume' => 300], ['price' => 8.5, 'volume' => 120]], $reader->getBuyOrders(self::TRITANIUM));
        $this->assertSame(
            [self::TRITANIUM => ['weightedPrice' => 9.0, 'coverage' => 1.0, 'ordersUsed' => 1]],
            $reader->getWeightedBuyPrices([self::TRITANIUM => 100]),
        );
        $this->assertSame(
            [self::TRITANIUM => ['weightedPrice' => 10.0, 'coverage' => 1.0, 'ordersUsed' => 1]],
            $reader->getWeightedSellPrices([self::TRITANIUM => 100]),
        );
        $this->assertSame([], $this->requestedBatches);
    }

    public function testWeightedBuyPriceWithFallbackFetchesTheBuySideOfATypeAbsentFromTheStore(): void
    {
        $reader = $this->readerOverEsiOrders([
            self::TRITANIUM => [$this->esiOrder(10.0, 500, false), $this->esiOrder(9.0, 300, true)],
        ]);

        $weighted = $reader->getWeightedBuyPricesWithFallback([self::TRITANIUM => 100]);

        $this->assertSame([self::TRITANIUM => ['weightedPrice' => 9.0, 'coverage' => 1.0, 'ordersUsed' => 1]], $weighted);
        $this->assertCount(1, $this->requestedBatches);
    }

    public function testWeightedBuyPriceWithFallbackStacksTheFetchedBuyOrdersFromTheHighestPrice(): void
    {
        $reader = $this->readerOverEsiOrders([
            self::PYERITE => [
                $this->esiOrder(9.25, 400, true),
                $this->esiOrder(9.75, 410, false),
                $this->esiOrder(9.5, 100, true),
            ],
        ]);

        $weighted = $reader->getWeightedBuyPricesWithFallback([self::PYERITE => 200]);

        $this->assertSame([self::PYERITE => ['weightedPrice' => 9.375, 'coverage' => 1.0, 'ordersUsed' => 2]], $weighted);
    }

    public function testWeightedBuyPriceWithFallbackReadsTheStoredBuyBookWithoutCallingEsi(): void
    {
        $this->store->storeOrderBooks(OrderBookStore::BUY_SIDE, [
            self::TRITANIUM => [['price' => 9.0, 'volume' => 300]],
        ]);

        $weighted = $this->readerOverEsiOrders([])->getWeightedBuyPricesWithFallback([self::TRITANIUM => 100]);

        $this->assertSame([self::TRITANIUM => ['weightedPrice' => 9.0, 'coverage' => 1.0, 'ordersUsed' => 1]], $weighted);
        $this->assertSame([], $this->requestedBatches);
    }

    public function testOrderBooksWithFallbackFetchBothSidesOfATypeAbsentFromTheStoreAndCacheThem(): void
    {
        $reader = $this->readerOverEsiOrders([
            self::PYERITE => [
                $this->esiOrder(10.25, 220, false),
                $this->esiOrder(8.5, 150, true),
                $this->esiOrder(9.75, 410, false),
                $this->esiOrder(9.25, 700, true),
            ],
        ]);

        $expected = [
            'sell' => [['price' => 9.75, 'volume' => 410], ['price' => 10.25, 'volume' => 220]],
            'buy' => [['price' => 9.25, 'volume' => 700], ['price' => 8.5, 'volume' => 150]],
        ];

        $this->assertSame($expected, $reader->getOrderBooksWithFallback(self::PYERITE));
        $this->assertSame($expected, $reader->getOrderBooksWithFallback(self::PYERITE));
        $this->assertCount(1, $this->requestedBatches);
    }

    public function testOrderBooksWithFallbackReadTheStoredBuyBookOfATypeWithoutSellOrdersAndSkipEsi(): void
    {
        $this->store->storeOrderBooks(OrderBookStore::BUY_SIDE, [
            self::MEXALLON => [['price' => 4.5, 'volume' => 1000], ['price' => 4.25, 'volume' => 60]],
        ]);

        $books = $this->readerOverEsiOrders([
            self::MEXALLON => [$this->esiOrder(5.5, 90, false), $this->esiOrder(5.0, 80, true)],
        ])->getOrderBooksWithFallback(self::MEXALLON);

        $this->assertSame([
            'sell' => [],
            'buy' => [['price' => 4.5, 'volume' => 1000], ['price' => 4.25, 'volume' => 60]],
        ], $books);
        $this->assertSame([], $this->requestedBatches);
    }

    private function readerOverEsiSellPrices(array $sellPriceByTypeId): JitaPriceReader
    {
        $ordersByTypeId = [];
        foreach ($sellPriceByTypeId as $typeId => $sellPrice) {
            $ordersByTypeId[$typeId] = [$this->esiOrder($sellPrice, 25, false), $this->esiOrder($sellPrice - 1.0, 40, true)];
        }

        return $this->readerOverEsiOrders($ordersByTypeId);
    }

    private function readerOverEsiOrders(array $ordersByTypeId): JitaPriceReader
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getBatch')->willReturnCallback(function (array $endpoints) use ($ordersByTypeId): array {
            $this->requestedBatches[] = $endpoints;

            return array_map(
                static fn (int $typeId): ?array => $ordersByTypeId[$typeId] ?? null,
                array_combine(array_keys($endpoints), array_keys($endpoints)),
            );
        });
        $sync = new JitaOrderBookSync($esiClient, $this->store, new MarketSyncTypeSelection($this->createStub(Connection::class)), new NullLogger());

        return new JitaPriceReader($this->store, $sync, new OrderBookPricing(), $this->cache, new NullLogger());
    }

    private function esiOrder(float $price, int $volumeRemain, bool $isBuyOrder): array
    {
        return ['price' => $price, 'volume_remain' => $volumeRemain, 'location_id' => EveConstants::JITA_STATION_ID, 'is_buy_order' => $isBuyOrder];
    }
}
