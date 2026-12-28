<?php

declare(strict_types=1);

namespace App\Service\Market;

use App\Constant\EveConstants;
use App\Service\ESI\EsiClient;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class RegionalVolumeService
{
    private const THE_FORGE_REGION_ID = EveConstants::THE_FORGE_REGION_ID;
    private const SYNC_BATCH_SIZE = 20;
    private const ON_DEMAND_BATCH_SIZE = 10;
    private const VOLUME_CACHE_PREFIX = 'jita_volume_';
    private const REGIONAL_VOLUME_CACHE_FORMAT_PREFIX = 'volume_%d_';
    private const VOLUME_CACHE_TTL = 86400;
    private const REGIONAL_VOLUME_CACHE_TTL = 172800;
    private const MAX_CONSECUTIVE_FAILED_BATCHES = 3;

    public function __construct(
        private EsiClient $esiClient,
        #[Autowire(service: 'structure_market.cache')]
        private CacheItemPoolInterface $cache,
        private AverageDailyVolume $averageDailyVolume,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float> typeId => avgDailyVolume
     */
    public function getCachedDailyVolumes(array $typeIds): array
    {
        $result = [];
        foreach ($typeIds as $typeId) {
            $cacheItem = $this->cache->getItem(self::VOLUME_CACHE_PREFIX . $typeId);
            if ($cacheItem->isHit()) {
                $result[$typeId] = (float) $cacheItem->get();
            }
        }

        return $result;
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float> typeId => avgDailyVolume
     */
    public function getCachedDailyVolumesForRegion(int $regionId, array $typeIds): array
    {
        $cachePrefix = $this->volumeCachePrefix($regionId);

        $result = [];
        foreach ($typeIds as $typeId) {
            $cacheItem = $this->cache->getItem($cachePrefix . $typeId);
            if ($cacheItem->isHit()) {
                $result[$typeId] = (float) $cacheItem->get();
            }
        }

        return $result;
    }

    /**
     * @param int[] $typeIds
     * @return array{synced: int, failed: int, aborted: bool}
     */
    public function syncRegionalDailyVolumes(int $regionId, array $typeIds): array
    {
        $cachePrefix = $this->volumeCachePrefix($regionId);
        $synced = 0;
        $failed = 0;
        $consecutiveFailedBatches = 0;

        foreach (array_chunk($typeIds, self::SYNC_BATCH_SIZE) as $batch) {
            $endpoints = [];
            foreach ($batch as $typeId) {
                $endpoints[$typeId] = sprintf('/markets/%d/history/?type_id=%d', $regionId, $typeId);
            }

            $histories = $this->fetchSuccessfulResponses($endpoints);

            foreach ($histories as $typeId => $history) {
                /** @var list<array{date: string, order_count: int, volume: int, lowest: float, highest: float, average: float}> $history */
                $cacheItem = $this->cache->getItem($cachePrefix . $typeId);
                $cacheItem->set($this->averageDailyVolume->averageDailyVolume($history));
                $cacheItem->expiresAfter(self::REGIONAL_VOLUME_CACHE_TTL);
                $this->cache->save($cacheItem);
            }

            $synced += count($histories);
            $failed += count($batch) - count($histories);
            $consecutiveFailedBatches = $histories === [] ? $consecutiveFailedBatches + 1 : 0;

            if ($consecutiveFailedBatches >= self::MAX_CONSECUTIVE_FAILED_BATCHES) {
                $this->logger->warning('Regional volume sync abandoned, ESI keeps failing', [
                    'regionId' => $regionId,
                    'synced' => $synced,
                    'failed' => $failed,
                ]);

                return ['synced' => $synced, 'failed' => $failed, 'aborted' => true];
            }
        }

        return ['synced' => $synced, 'failed' => $failed, 'aborted' => false];
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float> typeId => avgDailyVolume
     */
    public function getAverageDailyVolumes(array $typeIds): array
    {
        return $this->fetchDailyVolumesForRegion(
            self::THE_FORGE_REGION_ID,
            $typeIds,
            self::VOLUME_CACHE_PREFIX,
        );
    }

    /**
     * @param int[] $typeIds
     * @return array<int, float> typeId => avgDailyVolume
     */
    private function fetchDailyVolumesForRegion(int $regionId, array $typeIds, string $cachePrefix): array
    {
        $result = [];
        $uncachedTypeIds = [];

        foreach ($typeIds as $typeId) {
            $cacheItem = $this->cache->getItem($cachePrefix . $typeId);

            if ($cacheItem->isHit()) {
                /** @var float $volume */
                $volume = $cacheItem->get();
                $result[$typeId] = $volume;
            } else {
                $uncachedTypeIds[] = $typeId;
            }
        }

        if (empty($uncachedTypeIds)) {
            return $result;
        }

        $this->logger->info('Fetching market history for volume averages', [
            'regionId' => $regionId,
            'typeCount' => count($uncachedTypeIds),
        ]);

        foreach (array_chunk($uncachedTypeIds, self::ON_DEMAND_BATCH_SIZE) as $batch) {
            $endpoints = [];
            foreach ($batch as $typeId) {
                $endpoints[$typeId] = sprintf('/markets/%d/history/?type_id=%d', $regionId, $typeId);
            }

            foreach ($this->fetchSuccessfulResponses($endpoints) as $typeId => $history) {
                /** @var list<array{date: string, order_count: int, volume: int, lowest: float, highest: float, average: float}> $history */
                $avgVolume = $this->averageDailyVolume->averageDailyVolume($history);

                $result[$typeId] = $avgVolume;

                $cacheItem = $this->cache->getItem($cachePrefix . $typeId);
                $cacheItem->set($avgVolume);
                $cacheItem->expiresAfter(self::VOLUME_CACHE_TTL);
                $this->cache->save($cacheItem);
            }
        }

        return $result;
    }

    private function volumeCachePrefix(int $regionId): string
    {
        return $regionId === self::THE_FORGE_REGION_ID
            ? self::VOLUME_CACHE_PREFIX
            : sprintf(self::REGIONAL_VOLUME_CACHE_FORMAT_PREFIX, $regionId);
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
}
