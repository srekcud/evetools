<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Esi;

use App\Industry\Application\SystemCostIndices;
use App\Industry\Domain\ActivityKind;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

final class EsiSystemCostIndices implements SystemCostIndices, ResetInterface
{
    /** @var array<int, array<string, float|null>> by solar system, then by activity */
    private array $costIndices = [];

    public function __construct(
        #[Autowire(service: 'esi_cost_index.cache')]
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function reset(): void
    {
        $this->costIndices = [];
    }

    public function costIndexOf(int $solarSystemId, ActivityKind $activity): ?float
    {
        if (!\array_key_exists($activity->name, $this->costIndices[$solarSystemId] ?? [])) {
            $this->costIndices[$solarSystemId][$activity->name] = $this->readCostIndex($solarSystemId, self::esiActivityOf($activity));
        }

        return $this->costIndices[$solarSystemId][$activity->name];
    }

    private function readCostIndex(int $solarSystemId, string $esiActivity): ?float
    {
        $cacheItem = $this->cache->getItem(EsiCostIndexCacheKeys::costIndex($solarSystemId, $esiActivity));
        if (!$cacheItem->isHit()) {
            return null;
        }

        /** @var float $costIndex */
        $costIndex = $cacheItem->get();

        return $costIndex;
    }

    private static function esiActivityOf(ActivityKind $activity): string
    {
        return match ($activity) {
            ActivityKind::Manufacturing => 'manufacturing',
            ActivityKind::Reaction => 'reaction',
            ActivityKind::Copying => 'copying',
            ActivityKind::Invention => 'invention',
            ActivityKind::ResearchMaterial => 'researching_material_efficiency',
            ActivityKind::ResearchTime => 'researching_time_efficiency',
        };
    }
}
