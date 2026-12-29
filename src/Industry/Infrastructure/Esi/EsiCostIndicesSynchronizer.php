<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Esi;

use App\Industry\Application\CostIndicesSynchronizer;
use App\Service\ESI\EsiClient;
use App\Service\ESI\PublicEsiFetch;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class EsiCostIndicesSynchronizer implements CostIndicesSynchronizer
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
        $this->logger->info('Fetching ESI system cost indices');

        /** @var list<array{solar_system_id: int, cost_indices: list<array{activity: string, cost_index: float}>}> $systems */
        $systems = PublicEsiFetch::get($this->esiClient, '/industry/systems/');

        $count = 0;
        foreach ($systems as $system) {
            $solarSystemId = $system['solar_system_id'];

            foreach ($system['cost_indices'] as $index) {
                $cacheItem = $this->cache->getItem(EsiCostIndexCacheKeys::costIndex($solarSystemId, $index['activity']));
                $cacheItem->set($index['cost_index']);
                $cacheItem->expiresAfter(EsiCostIndexCacheKeys::COST_INDEX_TTL_SECONDS);
                $this->cache->save($cacheItem);
            }

            $count++;
        }

        $this->logger->info('ESI system cost indices cached', ['count' => $count]);

        return $count;
    }
}
