<?php

declare(strict_types=1);

namespace App\Service;

use App\Service\Market\JitaOrderBookSync;
use App\Service\Market\JitaPriceReader;
use App\Service\Market\OrderBookPricing;
use App\Service\Market\OrderBookStore;
use App\Service\Market\RegionalVolumeService;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Service for syncing and caching Jita (The Forge) market prices.
 * Runs as a background job to keep prices up-to-date.
 *
 * Stores an order book (top N orders) per type to support weighted price calculations.
 */
class JitaMarketService implements ResetInterface
{
    public const float CHEAPEST_PERCENTILE = OrderBookPricing::CHEAPEST_PERCENTILE;

    public function __construct(
        private readonly JitaOrderBookSync $orderBookSync,
        private readonly JitaPriceReader $priceReader,
        private readonly RegionalVolumeService $regionalVolumes,
        private readonly OrderBookStore $orderBookStore,
    ) {
    }

    /**
     * Sync all Jita market prices for industry materials.
     * Uses batched requests to avoid OOM with large datasets.
     *
     * @return array{success: true, typeCount: int, duration: float}|array{success: false, typeCount: int, duration: float, error: string}
     */
    public function syncJitaMarket(): array
    {
        return $this->orderBookSync->syncJitaMarket();
    }

    /**
     * Refresh prices for specific type IDs and merge into the main cache.
     * Used for frequent alert price checks without doing a full region sync.
     *
     * @param int[] $typeIds
     * @return array{success: bool, typeCount: int, duration: float, error?: string}
     */
    public function refreshPricesForTypes(array $typeIds): array
    {
        return $this->orderBookSync->refreshPricesForTypes($typeIds);
    }

    /**
     * Get the lowest sell price for a type from cached Jita prices.
     * Returns the best (first) price from the order book.
     */
    public function getPrice(int $typeId): ?float
    {
        return $this->priceReader->getPrice($typeId);
    }

    /**
     * Get prices for multiple types at once.
     *
     * @param int[] $typeIds
     * @return array<int, float|null>
     */
    public function getPrices(array $typeIds): array
    {
        return $this->priceReader->getPrices($typeIds);
    }

    /**
     * Get buy prices for multiple types at once.
     *
     * @param int[] $typeIds
     * @return array<int, float|null>
     */
    public function getBuyPrices(array $typeIds): array
    {
        return $this->priceReader->getBuyPrices($typeIds);
    }

    /**
     * Get sell prices for multiple types, with on-demand ESI fallback for types not in the cache.
     * Uses the background-synced order book first, then fetches missing types from ESI.
     *
     * @param int[] $typeIds
     * @return array<int, float|null>
     */
    public function getPricesWithFallback(array $typeIds): array
    {
        return $this->priceReader->getPricesWithFallback($typeIds);
    }

    /**
     * Get buy prices for multiple types, with on-demand ESI fallback for types not in the cache.
     *
     * @param int[] $typeIds
     * @return array<int, float|null>
     */
    public function getBuyPricesWithFallback(array $typeIds): array
    {
        return $this->priceReader->getBuyPricesWithFallback($typeIds);
    }

    /**
     * Get weighted sell prices with on-demand ESI fallback for types not in the cache.
     *
     * @param array<int, int> $typeQuantities typeId => quantity
     * @return array<int, array{weightedPrice: float, coverage?: float, ordersUsed: int}|null>
     */
    public function getWeightedSellPricesWithFallback(array $typeQuantities): array
    {
        return $this->priceReader->getWeightedSellPricesWithFallback($typeQuantities);
    }

    /**
     * @param list<array{typeId: int, quantity: int}> $requests
     * @return list<array{weightedPrice: float, coverage?: float, ordersUsed: int}|null> aligned on $requests
     */
    public function getCachedWeightedSellQuotes(array $requests): array
    {
        return $this->priceReader->getCachedWeightedSellQuotes($requests);
    }

    /**
     * @param list<array{typeId: int, quantity: int}> $requests
     * @return list<array{weightedPrice: float, coverage?: float, ordersUsed: int}|null> aligned on $requests
     */
    public function getWeightedSellQuotesWithFallback(array $requests): array
    {
        return $this->priceReader->getWeightedSellQuotesWithFallback($requests);
    }

    /**
     * Get weighted buy prices with on-demand ESI fallback for types not in the cache.
     *
     * @param array<int, int> $typeQuantities typeId => quantity
     * @return array<int, array{weightedPrice: float, coverage: float, ordersUsed: int}|null>
     */
    public function getWeightedBuyPricesWithFallback(array $typeQuantities): array
    {
        return $this->priceReader->getWeightedBuyPricesWithFallback($typeQuantities);
    }

    /**
     * Get cached daily volumes only (no ESI fetch for uncached types).
     * Types without cached volume data are absent from the result.
     * Uses Jita (The Forge) cache keys.
     *
     * @param int[] $typeIds
     * @return array<int, float> typeId => avgDailyVolume
     */
    public function getCachedDailyVolumes(array $typeIds): array
    {
        return $this->regionalVolumes->getCachedDailyVolumes($typeIds);
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float> typeId => avgDailyVolume
     */
    public function getCachedDailyVolumesForRegion(int $regionId, array $typeIds): array
    {
        return $this->regionalVolumes->getCachedDailyVolumesForRegion($regionId, $typeIds);
    }

    /**
     * @param int[] $typeIds
     * @return array{synced: int, failed: int, aborted: bool}
     */
    public function syncRegionalDailyVolumes(int $regionId, array $typeIds): array
    {
        return $this->regionalVolumes->syncRegionalDailyVolumes($regionId, $typeIds);
    }

    /**
     * Fetch average daily volume for multiple types from ESI market history (The Forge).
     * Caches per-type with 24h TTL to avoid repeated calls.
     * Averages the last 30 days of data.
     *
     * @param int[] $typeIds
     * @return array<int, float> typeId => avgDailyVolume
     */
    public function getAverageDailyVolumes(array $typeIds): array
    {
        return $this->regionalVolumes->getAverageDailyVolumes($typeIds);
    }

    /**
     * Calculate weighted average sell price for a given quantity.
     * Stacks orders from best (cheapest) to worst until the quantity is covered.
     *
     * @return array{weightedPrice: float, coverage: float, ordersUsed: int}|null
     */
    public function getWeightedSellPrice(int $typeId, int $quantity): ?array
    {
        return $this->priceReader->getWeightedSellPrice($typeId, $quantity);
    }

    /**
     * Calculate weighted sell prices for multiple type/quantity pairs.
     *
     * @param array<int, int> $typeQuantities typeId => quantity
     * @return array<int, array{weightedPrice: float, coverage: float, ordersUsed: int}|null>
     */
    public function getWeightedSellPrices(array $typeQuantities): array
    {
        return $this->priceReader->getWeightedSellPrices($typeQuantities);
    }

    /**
     * Calculate weighted buy prices for multiple type/quantity pairs.
     *
     * @param array<int, int> $typeQuantities typeId => quantity
     * @return array<int, array{weightedPrice: float, coverage: float, ordersUsed: int}|null>
     */
    public function getWeightedBuyPrices(array $typeQuantities): array
    {
        return $this->priceReader->getWeightedBuyPrices($typeQuantities);
    }

    /**
     * Get Ravworks-style pricing: weighted average of the cheapest percentile of sell orders by volume.
     *
     * For each typeId, takes sell orders sorted cheapest first, calculates total volume,
     * then accumulates orders until the target percentile of total volume is reached.
     * The last order is partially filled to match the target exactly.
     *
     * @param int[] $typeIds
     * @return array<int, float|null> typeId => percentile price (null if no orders)
     */
    public function getCheapestPercentilePrices(array $typeIds, float $percentile = self::CHEAPEST_PERCENTILE): array
    {
        return $this->priceReader->getCheapestPercentilePrices($typeIds, $percentile);
    }

    /**
     * Price of the best share of the buy volume: buy orders sorted highest first, accumulated until the target percentile of total buy volume is reached.
     *
     * @param int[] $typeIds
     * @return array<int, float|null> typeId => percentile price (null if no buy orders)
     */
    public function getBestBuyPercentilePrices(array $typeIds, float $percentile = self::CHEAPEST_PERCENTILE): array
    {
        return $this->priceReader->getBestBuyPercentilePrices($typeIds, $percentile);
    }

    /**
     * Get sell orders for a specific type from the cached order book.
     *
     * @return list<array{price: float, volume: int}>
     */
    public function getSellOrders(int $typeId): array
    {
        return $this->priceReader->getSellOrders($typeId);
    }

    /**
     * Get buy orders for a specific type from the cached order book.
     *
     * @return list<array{price: float, volume: int}>
     */
    public function getBuyOrders(int $typeId): array
    {
        return $this->priceReader->getBuyOrders($typeId);
    }

    /**
     * Get order books (sell + buy) for a single type, with on-demand ESI fallback.
     * Checks the background-synced cache first, then fetches from ESI if missing.
     *
     * @return array{sell: list<array{price: float, volume: int}>, buy: list<array{price: float, volume: int}>}
     */
    public function getOrderBooksWithFallback(int $typeId): array
    {
        return $this->priceReader->getOrderBooksWithFallback($typeId);
    }

    /**
     * Get the order book from cache.
     *
     * @return array<int, list<array{price: float, volume: int}>>|null
     */
    public function getOrderBook(string $cacheKey): ?array
    {
        return $this->orderBookStore->getOrderBook($cacheKey);
    }

    public function reset(): void
    {
        $this->orderBookStore->reset();
    }

    /**
     * Check if we have cached Jita prices.
     */
    public function hasCachedData(): bool
    {
        return $this->orderBookStore->hasCachedData();
    }

    /**
     * Get the last sync time.
     */
    public function getLastSyncTime(): ?\DateTimeImmutable
    {
        return $this->orderBookStore->getLastSyncTime();
    }
}
