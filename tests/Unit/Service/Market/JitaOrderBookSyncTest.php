<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Market;

use App\Constant\EveConstants;
use App\Service\ESI\EsiClient;
use App\Service\Market\JitaOrderBookSync;
use App\Service\Market\MarketSyncTypeSelection;
use App\Service\Market\OrderBookStore;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(JitaOrderBookSync::class)]
final class JitaOrderBookSyncTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int MEXALLON = 36;

    private OrderBookStore $store;
    private array $requestedBatches = [];

    protected function setUp(): void
    {
        $this->store = new OrderBookStore(new ArrayAdapter());
        $this->requestedBatches = [];
    }

    public function testFetchOrderBooksReadsEveryTypeInOneBatchAndLeavesOutTheTypesWhoseRequestFailed(): void
    {
        $sync = $this->syncOverOrders([
            self::TRITANIUM => [$this->esiOrder(3.875, 1200, false), $this->esiOrder(3.375, 5300, true)],
            self::PYERITE => null,
            self::MEXALLON => [],
        ]);

        $orderBooks = $sync->fetchOrderBooks([self::TRITANIUM, self::PYERITE, self::MEXALLON]);

        $this->assertSame([
            self::TRITANIUM => [
                'sell' => [['price' => 3.875, 'volume' => 1200]],
                'buy' => [['price' => 3.375, 'volume' => 5300]],
            ],
            self::MEXALLON => ['sell' => [], 'buy' => []],
        ], $orderBooks);
        $this->assertSame([[
            self::TRITANIUM => '/markets/10000002/orders/?order_type=all&type_id=34',
            self::PYERITE => '/markets/10000002/orders/?order_type=all&type_id=35',
            self::MEXALLON => '/markets/10000002/orders/?order_type=all&type_id=36',
        ]], $this->requestedBatches);
    }

    public function testOnlyTheTwentyBestOrdersOfEachSideSurviveWhenTheBestOnesArriveLast(): void
    {
        $orders = [];
        foreach (range(24, 0, -1) as $rank) {
            $orders[] = $this->esiOrder(100.0 + $rank * 0.5, 100 + $rank, false);
            $orders[] = $this->esiOrder(46.0 - $rank * 0.25, 700 + $rank, true);
        }
        $sync = $this->syncOverOrders([self::TRITANIUM => $orders]);

        $orderBook = $sync->fetchOrderBooks([self::TRITANIUM])[self::TRITANIUM];

        $this->assertCount(20, $orderBook['sell']);
        $this->assertCount(20, $orderBook['buy']);
        $this->assertSame(['price' => 100.0, 'volume' => 100], $orderBook['sell'][0]);
        $this->assertSame(['price' => 100.5, 'volume' => 101], $orderBook['sell'][1]);
        $this->assertSame(['price' => 109.5, 'volume' => 119], $orderBook['sell'][19]);
        $this->assertSame(['price' => 46.0, 'volume' => 700], $orderBook['buy'][0]);
        $this->assertSame(['price' => 45.75, 'volume' => 701], $orderBook['buy'][1]);
        $this->assertSame(['price' => 41.25, 'volume' => 719], $orderBook['buy'][19]);
        $this->assertSame(range(100, 119), array_column($orderBook['sell'], 'volume'));
        $this->assertSame(range(700, 719), array_column($orderBook['buy'], 'volume'));
    }

    public function testRefreshStoresTheFreshOrderBooksInTheStoreItReadsFrom(): void
    {
        $sync = $this->syncOverOrders([
            self::TRITANIUM => [$this->esiOrder(3.875, 1200, false)],
            self::PYERITE => [$this->esiOrder(47.125, 120, true)],
        ]);
        $this->assertNull($this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM]));

        $result = $sync->refreshPricesForTypes([self::TRITANIUM, self::PYERITE]);

        $this->assertTrue($result['success']);
        $this->assertSame([self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]]], $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM]));
        $this->assertSame([self::PYERITE => [['price' => 47.125, 'volume' => 120]]], $this->store->readOrderBooks(OrderBookStore::BUY_SIDE, [self::PYERITE]));
    }

    public function testSyncStoresTheSelectedTypesCompletesTheSyncAndReportsTheTypeCount(): void
    {
        $sync = $this->syncOverOrders([
            self::TRITANIUM => [$this->esiOrder(3.875, 1200, false)],
            self::PYERITE => [$this->esiOrder(9.75, 410, false)],
        ], [self::TRITANIUM, self::PYERITE]);

        $result = $sync->syncJitaMarket();

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['typeCount']);
        $this->assertTrue($this->store->hasCachedData());
        $this->assertSame(
            [self::TRITANIUM => [['price' => 3.875, 'volume' => 1200]], self::PYERITE => [['price' => 9.75, 'volume' => 410]]],
            $this->store->readOrderBooks(OrderBookStore::SELL_SIDE, [self::TRITANIUM, self::PYERITE]),
        );
    }

    public function testSyncReportsTheFailureOfTheTypeSelectionAndStoresNothing(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willThrowException(new \RuntimeException('SDE tables are missing'));
        $sync = new JitaOrderBookSync($this->createStub(EsiClient::class), $this->store, new MarketSyncTypeSelection($connection), new NullLogger());

        $result = $sync->syncJitaMarket();

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['typeCount']);
        $this->assertSame('SDE tables are missing', $result['error']);
        $this->assertFalse($this->store->hasCachedData());
    }

    private function syncOverOrders(array $ordersByTypeId, array $selectedTypeIds = []): JitaOrderBookSync
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getBatch')->willReturnCallback(function (array $endpoints) use ($ordersByTypeId): array {
            $this->requestedBatches[] = $endpoints;

            return array_map(
                static fn (int $typeId): ?array => $ordersByTypeId[$typeId] ?? null,
                array_combine(array_keys($endpoints), array_keys($endpoints)),
            );
        });
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturnCallback(
            static fn (string $sql): array => str_contains($sql, 'sde_industry_activity_materials') ? $selectedTypeIds : [],
        );

        return new JitaOrderBookSync($esiClient, $this->store, new MarketSyncTypeSelection($connection), new NullLogger());
    }

    private function esiOrder(float $price, int $volumeRemain, bool $isBuyOrder): array
    {
        return ['price' => $price, 'volume_remain' => $volumeRemain, 'location_id' => EveConstants::JITA_STATION_ID, 'is_buy_order' => $isBuyOrder];
    }
}
