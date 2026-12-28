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

    private function readerOverEsiSellPrices(array $sellPriceByTypeId): JitaPriceReader
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getBatch')->willReturnCallback(function (array $endpoints) use ($sellPriceByTypeId): array {
            $this->requestedBatches[] = $endpoints;

            return array_map(
                static fn (int $typeId): ?array => isset($sellPriceByTypeId[$typeId])
                    ? [['price' => $sellPriceByTypeId[$typeId], 'volume_remain' => 25, 'location_id' => EveConstants::JITA_STATION_ID, 'is_buy_order' => false]]
                    : null,
                array_combine(array_keys($endpoints), array_keys($endpoints)),
            );
        });
        $sync = new JitaOrderBookSync($esiClient, $this->store, new MarketSyncTypeSelection($this->createStub(Connection::class)), new NullLogger());

        return new JitaPriceReader($this->store, $sync, new OrderBookPricing(), $this->cache, new NullLogger());
    }
}
