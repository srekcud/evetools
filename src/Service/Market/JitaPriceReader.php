<?php

declare(strict_types=1);

namespace App\Service\Market;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class JitaPriceReader
{
    private const ON_DEMAND_BATCH_SIZE = 10;
    private const ON_DEMAND_CACHE_PREFIX = 'jita_ondemand_';
    private const ON_DEMAND_CACHE_TTL = 300;

    public function __construct(
        private OrderBookStore $orderBookStore,
        private JitaOrderBookSync $orderBookSync,
        private OrderBookPricing $pricing,
        #[Autowire(service: 'structure_market.cache')]
        private CacheItemPoolInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    public function getPrice(int $typeId): ?float
    {
        $orderBook = $this->orderBookStore->readOrderBooks(OrderBookStore::SELL_SIDE, [$typeId]);

        if ($orderBook === null) {
            return null;
        }

        $orders = $orderBook[$typeId] ?? [];

        return $orders[0]['price'] ?? null;
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float|null>
     */
    public function getPrices(array $typeIds): array
    {
        $result = [];
        foreach ($typeIds as $typeId) {
            $result[$typeId] = null;
        }

        $orderBook = $this->orderBookStore->readOrderBooks(OrderBookStore::SELL_SIDE, $typeIds);

        if ($orderBook === null) {
            return $result;
        }

        foreach ($typeIds as $typeId) {
            $orders = $orderBook[$typeId] ?? [];
            $result[$typeId] = $orders[0]['price'] ?? null;
        }

        return $result;
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float|null>
     */
    public function getBuyPrices(array $typeIds): array
    {
        $result = [];
        foreach ($typeIds as $typeId) {
            $result[$typeId] = null;
        }

        $orderBook = $this->orderBookStore->readOrderBooks(OrderBookStore::BUY_SIDE, $typeIds);

        if ($orderBook === null) {
            return $result;
        }

        foreach ($typeIds as $typeId) {
            $orders = $orderBook[$typeId] ?? [];
            $result[$typeId] = $orders[0]['price'] ?? null;
        }

        return $result;
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float|null>
     */
    public function getPricesWithFallback(array $typeIds): array
    {
        $result = $this->getPrices($typeIds);

        $missingTypeIds = [];
        foreach ($result as $typeId => $price) {
            if ($price === null) {
                $missingTypeIds[] = $typeId;
            }
        }

        if (empty($missingTypeIds)) {
            return $result;
        }

        $onDemandBooks = $this->fetchOnDemandOrderBooks($missingTypeIds);

        foreach ($missingTypeIds as $typeId) {
            $orders = $onDemandBooks['sell'][$typeId] ?? [];
            $result[$typeId] = $orders[0]['price'] ?? null;
        }

        return $result;
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float|null>
     */
    public function getBuyPricesWithFallback(array $typeIds): array
    {
        $result = $this->getBuyPrices($typeIds);

        $missingTypeIds = [];
        foreach ($result as $typeId => $price) {
            if ($price === null) {
                $missingTypeIds[] = $typeId;
            }
        }

        if (empty($missingTypeIds)) {
            return $result;
        }

        $onDemandBooks = $this->fetchOnDemandOrderBooks($missingTypeIds);

        foreach ($missingTypeIds as $typeId) {
            $orders = $onDemandBooks['buy'][$typeId] ?? [];
            $result[$typeId] = $orders[0]['price'] ?? null;
        }

        return $result;
    }

    /**
     * @param array<int, int> $typeQuantities typeId => quantity
     * @return array<int, array{weightedPrice: float, coverage?: float, ordersUsed: int}|null>
     */
    public function getWeightedSellPricesWithFallback(array $typeQuantities): array
    {
        $result = $this->getWeightedSellPrices($typeQuantities);

        $missingTypeIds = [];
        foreach ($result as $typeId => $data) {
            if ($data === null) {
                $missingTypeIds[] = $typeId;
            }
        }

        if (empty($missingTypeIds)) {
            return $result;
        }

        $onDemandBooks = $this->fetchOnDemandOrderBooks($missingTypeIds);

        foreach ($missingTypeIds as $typeId) {
            $orders = $onDemandBooks['sell'][$typeId] ?? [];
            $result[$typeId] = $this->pricing->weightedPrice($orders, $typeQuantities[$typeId]);
        }

        return $result;
    }

    /**
     * @param list<array{typeId: int, quantity: int}> $requests
     * @return list<array{weightedPrice: float, coverage?: float, ordersUsed: int}|null> aligned on $requests
     */
    public function getCachedWeightedSellQuotes(array $requests): array
    {
        if ($requests === []) {
            return [];
        }

        $orderBook = $this->orderBookStore->readOrderBooks(OrderBookStore::SELL_SIDE, array_column($requests, 'typeId'));

        return array_map(
            fn (array $request): ?array => $this->pricing->weightedPrice($orderBook[$request['typeId']] ?? [], $request['quantity']),
            $requests,
        );
    }

    /**
     * @param list<array{typeId: int, quantity: int}> $requests
     * @return list<array{weightedPrice: float, coverage?: float, ordersUsed: int}|null> aligned on $requests
     */
    public function getWeightedSellQuotesWithFallback(array $requests): array
    {
        $quotes = $this->getCachedWeightedSellQuotes($requests);
        $unquotedTypeIds = [];

        foreach ($requests as $index => $request) {
            if ($quotes[$index] === null && $request['quantity'] > 0) {
                $unquotedTypeIds[$request['typeId']] = $request['typeId'];
            }
        }

        if ($unquotedTypeIds === []) {
            return $quotes;
        }

        $onDemandBooks = $this->fetchOnDemandOrderBooks(array_values($unquotedTypeIds));

        return array_map(
            fn (array $request, ?array $quote): ?array => $quote === null && isset($unquotedTypeIds[$request['typeId']])
                ? $this->pricing->weightedPrice($onDemandBooks['sell'][$request['typeId']] ?? [], $request['quantity'])
                : $quote,
            $requests,
            $quotes,
        );
    }

    /**
     * @param array<int, int> $typeQuantities typeId => quantity
     * @return array<int, array{weightedPrice: float, coverage: float, ordersUsed: int}|null>
     */
    public function getWeightedBuyPricesWithFallback(array $typeQuantities): array
    {
        $result = $this->getWeightedBuyPrices($typeQuantities);

        $missingTypeIds = [];
        foreach ($result as $typeId => $data) {
            if ($data === null) {
                $missingTypeIds[] = $typeId;
            }
        }

        if (empty($missingTypeIds)) {
            return $result;
        }

        $onDemandBooks = $this->fetchOnDemandOrderBooks($missingTypeIds);

        foreach ($missingTypeIds as $typeId) {
            $orders = $onDemandBooks['buy'][$typeId] ?? [];
            $result[$typeId] = $this->pricing->weightedPrice($orders, $typeQuantities[$typeId]);
        }

        return $result;
    }

    /**
     * @return array{weightedPrice: float, coverage: float, ordersUsed: int}|null
     */
    public function getWeightedSellPrice(int $typeId, int $quantity): ?array
    {
        $orderBook = $this->orderBookStore->readOrderBooks(OrderBookStore::SELL_SIDE, [$typeId]);

        if ($orderBook === null) {
            return null;
        }

        $orders = $orderBook[$typeId] ?? [];

        return $this->pricing->weightedPrice($orders, $quantity);
    }

    /**
     * @param array<int, int> $typeQuantities typeId => quantity
     * @return array<int, array{weightedPrice: float, coverage: float, ordersUsed: int}|null>
     */
    public function getWeightedSellPrices(array $typeQuantities): array
    {
        $orderBook = $this->orderBookStore->readOrderBooks(OrderBookStore::SELL_SIDE, array_keys($typeQuantities));
        $result = [];

        foreach ($typeQuantities as $typeId => $quantity) {
            if ($orderBook === null) {
                $result[$typeId] = null;
                continue;
            }

            $orders = $orderBook[$typeId] ?? [];
            $result[$typeId] = $this->pricing->weightedPrice($orders, $quantity);
        }

        return $result;
    }

    /**
     * @param array<int, int> $typeQuantities typeId => quantity
     * @return array<int, array{weightedPrice: float, coverage: float, ordersUsed: int}|null>
     */
    public function getWeightedBuyPrices(array $typeQuantities): array
    {
        $orderBook = $this->orderBookStore->readOrderBooks(OrderBookStore::BUY_SIDE, array_keys($typeQuantities));
        $result = [];

        foreach ($typeQuantities as $typeId => $quantity) {
            if ($orderBook === null) {
                $result[$typeId] = null;
                continue;
            }

            $orders = $orderBook[$typeId] ?? [];
            $result[$typeId] = $this->pricing->weightedPrice($orders, $quantity);
        }

        return $result;
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float|null> typeId => percentile price (null if no orders)
     */
    public function getCheapestPercentilePrices(array $typeIds, float $percentile = OrderBookPricing::CHEAPEST_PERCENTILE): array
    {
        return $this->percentilePricesOfSide(OrderBookStore::SELL_SIDE, 'sell', $typeIds, $percentile);
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float|null> typeId => price of the best share of the buy volume (null if no buy orders)
     */
    public function getBestBuyPercentilePrices(array $typeIds, float $percentile = OrderBookPricing::CHEAPEST_PERCENTILE): array
    {
        return $this->percentilePricesOfSide(OrderBookStore::BUY_SIDE, 'buy', $typeIds, $percentile);
    }

    /**
     * @param int[] $typeIds
     * @param 'sell'|'buy' $onDemandKey
     * @return array<int, float|null>
     */
    private function percentilePricesOfSide(string $storeSide, string $onDemandKey, array $typeIds, float $percentile): array
    {
        $orderBook = $this->orderBookStore->readOrderBooks($storeSide, $typeIds);

        $result = [];
        $missingTypeIds = [];

        foreach ($typeIds as $typeId) {
            if ($orderBook === null || !array_key_exists($typeId, $orderBook)) {
                $missingTypeIds[] = $typeId;
                continue;
            }

            $result[$typeId] = $this->pricing->percentilePrice($orderBook[$typeId], $percentile);
        }

        if ($missingTypeIds !== []) {
            $onDemandBooks = $this->fetchOnDemandOrderBooks($missingTypeIds)[$onDemandKey];

            foreach ($missingTypeIds as $typeId) {
                $result[$typeId] = $this->pricing->percentilePrice($onDemandBooks[$typeId] ?? [], $percentile);
            }
        }

        return array_replace(array_fill_keys($typeIds, null), $result);
    }

    /**
     * @return list<array{price: float, volume: int}>
     */
    public function getSellOrders(int $typeId): array
    {
        $orderBook = $this->orderBookStore->readOrderBooks(OrderBookStore::SELL_SIDE, [$typeId]);

        if ($orderBook === null) {
            return [];
        }

        return $orderBook[$typeId] ?? [];
    }

    /**
     * @return list<array{price: float, volume: int}>
     */
    public function getBuyOrders(int $typeId): array
    {
        $orderBook = $this->orderBookStore->readOrderBooks(OrderBookStore::BUY_SIDE, [$typeId]);

        if ($orderBook === null) {
            return [];
        }

        return $orderBook[$typeId] ?? [];
    }

    /**
     * @return array{sell: list<array{price: float, volume: int}>, buy: list<array{price: float, volume: int}>}
     */
    public function getOrderBooksWithFallback(int $typeId): array
    {
        $sellOrders = $this->getSellOrders($typeId);
        $buyOrders = $this->getBuyOrders($typeId);

        if (!empty($sellOrders) || !empty($buyOrders)) {
            return ['sell' => $sellOrders, 'buy' => $buyOrders];
        }

        $onDemandBooks = $this->fetchOnDemandOrderBooks([$typeId]);

        return [
            'sell' => $onDemandBooks['sell'][$typeId] ?? [],
            'buy' => $onDemandBooks['buy'][$typeId] ?? [],
        ];
    }

    /**
     * @param int[] $typeIds
     * @return array{sell: array<int, list<array{price: float, volume: int}>>, buy: array<int, list<array{price: float, volume: int}>>}
     */
    private function fetchOnDemandOrderBooks(array $typeIds): array
    {
        $sellBooks = [];
        $buyBooks = [];
        $uncachedTypeIds = [];

        foreach ($typeIds as $typeId) {
            $cacheItem = $this->cache->getItem(self::ON_DEMAND_CACHE_PREFIX . $typeId);

            if ($cacheItem->isHit()) {
                /** @var array{sell: list<array{price: float, volume: int}>, buy: list<array{price: float, volume: int}>} $cached */
                $cached = $cacheItem->get();
                if (!empty($cached['sell'])) {
                    $sellBooks[$typeId] = $cached['sell'];
                }
                if (!empty($cached['buy'])) {
                    $buyBooks[$typeId] = $cached['buy'];
                }
            } else {
                $uncachedTypeIds[] = $typeId;
            }
        }

        if (empty($uncachedTypeIds)) {
            return ['sell' => $sellBooks, 'buy' => $buyBooks];
        }

        $this->logger->info('Fetching on-demand Jita prices for uncached types', [
            'typeCount' => count($uncachedTypeIds),
        ]);

        foreach (array_chunk($uncachedTypeIds, self::ON_DEMAND_BATCH_SIZE) as $batch) {
            foreach ($this->orderBookSync->fetchOrderBooks($batch) as $typeId => $orderBooks) {
                if (!empty($orderBooks['sell'])) {
                    $sellBooks[$typeId] = $orderBooks['sell'];
                }
                if (!empty($orderBooks['buy'])) {
                    $buyBooks[$typeId] = $orderBooks['buy'];
                }

                $cacheItem = $this->cache->getItem(self::ON_DEMAND_CACHE_PREFIX . $typeId);
                $cacheItem->set($orderBooks);
                $cacheItem->expiresAfter(self::ON_DEMAND_CACHE_TTL);
                $this->cache->save($cacheItem);
            }
        }

        return ['sell' => $sellBooks, 'buy' => $buyBooks];
    }
}
