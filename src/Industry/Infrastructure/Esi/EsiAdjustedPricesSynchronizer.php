<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Esi;

use App\Industry\Application\AdjustedPricesSynchronizer;
use App\Service\ESI\EsiClient;
use App\Service\ESI\PublicEsiFetch;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class EsiAdjustedPricesSynchronizer implements AdjustedPricesSynchronizer
{
    public function __construct(
        private EsiClient $esiClient,
        #[Autowire(service: 'esi_cost_index.cache')]
        private CacheItemPoolInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    public function sync(): int
    {
        $this->logger->info('Fetching ESI adjusted prices');

        /** @var list<array{type_id: int, adjusted_price?: float, average_price?: float}> $prices */
        $prices = PublicEsiFetch::get($this->esiClient, '/markets/prices/');

        $count = 0;
        foreach ($prices as $entry) {
            if (!isset($entry['adjusted_price'])) {
                continue;
            }

            $cacheItem = $this->cache->getItem(EsiCostIndexCacheKeys::adjustedPrice($entry['type_id']));
            $cacheItem->set($entry['adjusted_price']);
            $cacheItem->expiresAfter(EsiCostIndexCacheKeys::ADJUSTED_PRICE_TTL_SECONDS);
            $this->cache->save($cacheItem);

            $count++;
        }

        $this->logger->info('ESI adjusted prices cached', ['count' => $count]);

        return $count;
    }
}
