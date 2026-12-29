<?php

declare(strict_types=1);

namespace App\Service\Market;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

final class OrderBookStore implements ResetInterface
{
    public const SELL_SIDE = 'sell';
    public const BUY_SIDE = 'buy';

    private const CACHE_KEY = 'jita_market_prices';
    private const CACHE_KEY_BUY = 'jita_market_buy_prices';
    private const CACHE_META_KEY = 'jita_market_meta';
    private const SIDE_KEY_PREFIXES = [
        self::SELL_SIDE => 'jita_orders_sell_',
        self::BUY_SIDE => 'jita_orders_buy_',
    ];
    private const LEGACY_SIDE_KEYS = [
        self::SELL_SIDE => self::CACHE_KEY,
        self::BUY_SIDE => self::CACHE_KEY_BUY,
    ];
    private const CACHE_TTL = 7200;

    /** @var array<string, array<int, list<array{price: float, volume: int}>>|null> */
    private array $orderBooks = [];

    /** @var array<string, array<int, list<array{price: float, volume: int}>|null>> */
    private array $typeOrders = [];

    private ?bool $synced = null;

    public function __construct(
        #[Autowire(service: 'structure_market.cache')]
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * @param int[] $typeIds
     * @return array<int, list<array{price: float, volume: int}>>|null null when the cache holds no order book at all
     */
    public function readOrderBooks(string $side, array $typeIds): ?array
    {
        if ($typeIds === []) {
            return [];
        }

        $unread = [];
        foreach ($typeIds as $typeId) {
            if (!\array_key_exists($typeId, $this->typeOrders[$side] ?? [])) {
                $unread[$typeId] = $typeId;
            }
        }
        if ($unread !== []) {
            $this->loadTypeOrders($side, array_values($unread));
        }

        $orderBook = [];
        foreach ($typeIds as $typeId) {
            $orders = $this->typeOrders[$side][$typeId];
            if ($orders !== null) {
                $orderBook[$typeId] = $orders;
            }
        }

        if ($orderBook === [] && !$this->holdsOrderBook($side)) {
            return null;
        }

        return $orderBook;
    }

    /**
     * @param array<int, list<array{price: float, volume: int}>> $orderBooks
     * @param int[] $clearedTypeIds types whose book of this side is dropped when absent from $orderBooks
     */
    public function storeOrderBooks(string $side, array $orderBooks, array $clearedTypeIds = []): void
    {
        $prefix = self::SIDE_KEY_PREFIXES[$side];
        $items = $this->cache->getItems(array_map(static fn (int $typeId): string => $prefix . $typeId, array_keys($orderBooks)));
        $itemsByKey = [];
        foreach ($items as $key => $item) {
            $itemsByKey[$key] = $item;
        }

        foreach ($orderBooks as $typeId => $orders) {
            $key = $prefix . $typeId;
            $item = $itemsByKey[$key] ?? $this->cache->getItem($key);
            $item->set($orders);
            $item->expiresAfter(self::CACHE_TTL);
            $this->cache->saveDeferred($item);
        }

        $emptiedKeys = array_map(static fn (int $typeId): string => $prefix . $typeId, array_diff($clearedTypeIds, array_keys($orderBooks)));
        if ($emptiedKeys !== []) {
            $this->cache->deleteItems($emptiedKeys);
        }

        $this->cache->commit();
        $this->reset();
    }

    public function completeSync(int $typeCount): void
    {
        $this->cache->deleteItems([self::CACHE_KEY, self::CACHE_KEY_BUY]);
        $this->reset();

        $metaItem = $this->cache->getItem(self::CACHE_META_KEY);
        $metaItem->set([
            'syncedAt' => new \DateTimeImmutable(),
            'typeCount' => $typeCount,
        ]);
        $metaItem->expiresAfter(self::CACHE_TTL);
        $this->cache->save($metaItem);
    }

    /**
     * @return array<int, list<array{price: float, volume: int}>>|null
     */
    public function getOrderBook(string $cacheKey): ?array
    {
        if (\array_key_exists($cacheKey, $this->orderBooks)) {
            return $this->orderBooks[$cacheKey];
        }

        $cacheItem = $this->cache->getItem($cacheKey);

        if (!$cacheItem->isHit()) {
            return $this->orderBooks[$cacheKey] = null;
        }

        /** @var array<int, list<array{price: float, volume: int}>> $data */
        $data = $cacheItem->get();

        return $this->orderBooks[$cacheKey] = $data;
    }

    public function hasCachedData(): bool
    {
        return $this->isSynced() || $this->cache->getItem(self::CACHE_KEY)->isHit();
    }

    public function getLastSyncTime(): ?\DateTimeImmutable
    {
        $cacheItem = $this->cache->getItem(self::CACHE_META_KEY);

        if (!$cacheItem->isHit()) {
            return null;
        }

        /** @var array{syncedAt: \DateTimeImmutable, typeCount: int} $meta */
        $meta = $cacheItem->get();

        return $meta['syncedAt'];
    }

    public function reset(): void
    {
        $this->orderBooks = [];
        $this->typeOrders = [];
        $this->synced = null;
    }

    /**
     * @param list<int> $typeIds
     */
    private function loadTypeOrders(string $side, array $typeIds): void
    {
        $prefix = self::SIDE_KEY_PREFIXES[$side];
        $items = $this->cache->getItems(array_map(static fn (int $typeId): string => $prefix . $typeId, $typeIds));
        $itemsByKey = [];
        foreach ($items as $key => $item) {
            $itemsByKey[$key] = $item;
        }

        $legacyBook = null;
        $legacyBookRead = false;
        foreach ($typeIds as $typeId) {
            $item = $itemsByKey[$prefix . $typeId] ?? null;
            if ($item !== null && $item->isHit()) {
                /** @var list<array{price: float, volume: int}> $orders */
                $orders = $item->get();
                $this->typeOrders[$side][$typeId] = $orders;
                continue;
            }

            if (!$legacyBookRead) {
                $legacyBook = $this->getOrderBook(self::LEGACY_SIDE_KEYS[$side]);
                $legacyBookRead = true;
            }
            $this->typeOrders[$side][$typeId] = $legacyBook[$typeId] ?? null;
        }
    }

    private function holdsOrderBook(string $side): bool
    {
        return $this->isSynced() || $this->getOrderBook(self::LEGACY_SIDE_KEYS[$side]) !== null;
    }

    private function isSynced(): bool
    {
        return $this->synced ??= $this->cache->getItem(self::CACHE_META_KEY)->isHit();
    }
}
