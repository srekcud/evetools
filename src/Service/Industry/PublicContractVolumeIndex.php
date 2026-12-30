<?php

declare(strict_types=1);

namespace App\Service\Industry;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class PublicContractVolumeIndex
{
    public const string THE_FORGE_CACHE_KEY = 'public_contract_volumes_forge';

    public function __construct(
        #[Autowire(service: 'public_contracts.cache')]
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * @return list<array{price: float, volume: float}>|null
     */
    public function theForgeContracts(): ?array
    {
        $cacheItem = $this->cache->getItem(self::THE_FORGE_CACHE_KEY);
        if (!$cacheItem->isHit()) {
            return null;
        }

        /** @var list<array{price: float, volume: float}> */
        return $cacheItem->get();
    }
}
