<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Esi;

use App\Industry\Application\AdjustedPrices;
use App\Industry\Domain\Isk;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

final class EsiAdjustedPrices implements AdjustedPrices, ResetInterface
{
    /** @var array<int, Isk|null> by typeId */
    private array $adjustedPricesByTypeId = [];

    public function __construct(
        #[Autowire(service: 'esi_cost_index.cache')]
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function reset(): void
    {
        $this->adjustedPricesByTypeId = [];
    }

    public function adjustedPriceOf(int $typeId): ?Isk
    {
        if (!\array_key_exists($typeId, $this->adjustedPricesByTypeId)) {
            $this->adjustedPricesByTypeId[$typeId] = $this->readAdjustedPrice($typeId);
        }

        return $this->adjustedPricesByTypeId[$typeId];
    }

    public function adjustedPricesOf(array $typeIds): array
    {
        $adjustedPrices = [];
        foreach ($typeIds as $typeId) {
            $adjustedPrice = $this->adjustedPriceOf($typeId);
            if (null !== $adjustedPrice) {
                $adjustedPrices[$typeId] = $adjustedPrice;
            }
        }

        return $adjustedPrices;
    }

    private function readAdjustedPrice(int $typeId): ?Isk
    {
        $cacheItem = $this->cache->getItem(EsiCostIndexCacheKeys::adjustedPrice($typeId));
        if (!$cacheItem->isHit()) {
            return null;
        }

        $adjustedPrice = (float) $cacheItem->get();
        if ($adjustedPrice <= 0.0) {
            return null;
        }

        return new Isk($adjustedPrice);
    }
}
