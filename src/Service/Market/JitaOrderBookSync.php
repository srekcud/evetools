<?php

declare(strict_types=1);

namespace App\Service\Market;

use App\Constant\EveConstants;
use App\Service\ESI\EsiClient;
use Psr\Log\LoggerInterface;

final readonly class JitaOrderBookSync
{
    private const JITA_STATION_ID = EveConstants::JITA_STATION_ID;
    private const THE_FORGE_REGION_ID = EveConstants::THE_FORGE_REGION_ID;
    private const MAX_ORDERS_PER_TYPE = 20;
    private const SYNC_BATCH_SIZE = 20;

    public function __construct(
        private EsiClient $esiClient,
        private OrderBookStore $orderBookStore,
        private MarketSyncTypeSelection $typeSelection,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{success: true, typeCount: int, duration: float}|array{success: false, typeCount: int, duration: float, error: string}
     */
    public function syncJitaMarket(): array
    {
        $startTime = microtime(true);

        try {
            $typeIds = $this->typeSelection->getIndustryMaterialTypeIds();

            $this->logger->info('Fetching Jita prices for industry materials', [
                'typeCount' => count($typeIds),
            ]);

            $allPrices = $this->fetchPricesInBatches($typeIds);

            $this->orderBookStore->storeOrderBooks(OrderBookStore::SELL_SIDE, $allPrices['sell'], $typeIds);
            $this->orderBookStore->storeOrderBooks(OrderBookStore::BUY_SIDE, $allPrices['buy'], $typeIds);
            $this->orderBookStore->completeSync(count($allPrices['sell']));

            $duration = round(microtime(true) - $startTime, 2);

            return [
                'success' => true,
                'typeCount' => count($allPrices['sell']),
                'duration' => $duration,
            ];
        } catch (\Throwable $e) {
            $this->logger->error('Jita market sync failed', [
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'typeCount' => 0,
                'duration' => round(microtime(true) - $startTime, 2),
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param int[] $typeIds
     * @return array{success: bool, typeCount: int, duration: float, error?: string}
     */
    public function refreshPricesForTypes(array $typeIds): array
    {
        $startTime = microtime(true);

        if (empty($typeIds)) {
            return [
                'success' => true,
                'typeCount' => 0,
                'duration' => 0.0,
            ];
        }

        try {
            $this->logger->info('Refreshing Jita prices for alert types', [
                'typeCount' => count($typeIds),
            ]);

            $freshBooks = $this->fetchPricesInBatches($typeIds);

            $this->orderBookStore->storeOrderBooks(OrderBookStore::SELL_SIDE, $freshBooks['sell']);
            $this->orderBookStore->storeOrderBooks(OrderBookStore::BUY_SIDE, $freshBooks['buy']);

            $duration = round(microtime(true) - $startTime, 2);

            return [
                'success' => true,
                'typeCount' => count($typeIds),
                'duration' => $duration,
            ];
        } catch (\Throwable $e) {
            $this->logger->error('Alert price refresh failed', [
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'typeCount' => 0,
                'duration' => round(microtime(true) - $startTime, 2),
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param int[] $typeIds
     * @return array<int, array{sell: list<array{price: float, volume: int}>, buy: list<array{price: float, volume: int}>}>
     */
    public function fetchOrderBooks(array $typeIds): array
    {
        $orderBooks = [];

        foreach ($this->fetchSuccessfulResponses($this->orderEndpoints($typeIds)) as $typeId => $orders) {
            /** @var list<array<string, mixed>> $orders */
            $orderBooks[$typeId] = $this->collectOrderBooks($orders);
        }

        return $orderBooks;
    }

    /**
     * @param int[] $typeIds
     * @return array{sell: array<int, list<array{price: float, volume: int}>>, buy: array<int, list<array{price: float, volume: int}>>}
     */
    private function fetchPricesInBatches(array $typeIds): array
    {
        $sellOrderBooks = [];
        $buyOrderBooks = [];
        $batches = array_chunk($typeIds, self::SYNC_BATCH_SIZE);
        $totalBatches = count($batches);

        foreach ($batches as $batchIndex => $batch) {
            foreach ($this->fetchOrderBooks($batch) as $typeId => $orderBooks) {
                if (!empty($orderBooks['sell'])) {
                    $sellOrderBooks[$typeId] = $orderBooks['sell'];
                }
                if (!empty($orderBooks['buy'])) {
                    $buyOrderBooks[$typeId] = $orderBooks['buy'];
                }
            }

            if (($batchIndex + 1) % 10 === 0) {
                $this->logger->info('Jita sync progress', [
                    'batch' => $batchIndex + 1,
                    'totalBatches' => $totalBatches,
                    'sellTypesFound' => count($sellOrderBooks),
                    'buyTypesFound' => count($buyOrderBooks),
                ]);
            }
        }

        $this->logger->info('Jita price fetch completed', [
            'totalTypes' => count($typeIds),
            'sellTypesFound' => count($sellOrderBooks),
            'buyTypesFound' => count($buyOrderBooks),
        ]);

        return ['sell' => $sellOrderBooks, 'buy' => $buyOrderBooks];
    }

    /**
     * @param array<int, string> $endpoints
     * @return array<int, array<mixed>>
     */
    private function fetchSuccessfulResponses(array $endpoints): array
    {
        return array_filter(
            $this->esiClient->getBatch($endpoints),
            static fn (?array $responseBody): bool => $responseBody !== null,
        );
    }

    /**
     * @param int[] $typeIds
     * @return array<int, string>
     */
    private function orderEndpoints(array $typeIds): array
    {
        $endpoints = [];
        foreach ($typeIds as $typeId) {
            $endpoints[$typeId] = sprintf('/markets/%d/orders/?order_type=all&type_id=%d', self::THE_FORGE_REGION_ID, $typeId);
        }

        return $endpoints;
    }

    /**
     * @param list<array<string, mixed>> $orders
     * @return array{sell: list<array{price: float, volume: int}>, buy: list<array{price: float, volume: int}>}
     */
    private function collectOrderBooks(array $orders): array
    {
        $jitaSellOrders = [];
        $regionSellOrders = [];
        $jitaBuyOrders = [];
        $regionBuyOrders = [];

        foreach ($orders as $order) {
            $price = (float) $order['price'];
            $volume = (int) $order['volume_remain'];
            $locationId = $order['location_id'];
            $isBuyOrder = (bool) $order['is_buy_order'];
            $entry = ['price' => $price, 'volume' => $volume];

            if ($isBuyOrder) {
                if ($locationId === self::JITA_STATION_ID) {
                    $jitaBuyOrders[] = $entry;
                }
                $regionBuyOrders[] = $entry;
            } else {
                if ($locationId === self::JITA_STATION_ID) {
                    $jitaSellOrders[] = $entry;
                }
                $regionSellOrders[] = $entry;
            }
        }

        $sellOrders = !empty($jitaSellOrders) ? $jitaSellOrders : $regionSellOrders;
        $buyOrders = !empty($jitaBuyOrders) ? $jitaBuyOrders : $regionBuyOrders;

        usort($sellOrders, static fn (array $a, array $b) => $a['price'] <=> $b['price']);

        usort($buyOrders, static fn (array $a, array $b) => $b['price'] <=> $a['price']);

        $sellOrders = \array_slice($sellOrders, 0, self::MAX_ORDERS_PER_TYPE);
        $buyOrders = \array_slice($buyOrders, 0, self::MAX_ORDERS_PER_TYPE);

        return ['sell' => $sellOrders, 'buy' => $buyOrders];
    }
}
