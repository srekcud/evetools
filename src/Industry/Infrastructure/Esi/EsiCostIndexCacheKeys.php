<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Esi;

final readonly class EsiCostIndexCacheKeys
{
    public const int ADJUSTED_PRICE_TTL_SECONDS = self::SYNC_INTERVALS_KEPT_IN_CACHE * self::ADJUSTED_PRICE_SYNC_INTERVAL_SECONDS;
    public const int COST_INDEX_TTL_SECONDS = self::SYNC_INTERVALS_KEPT_IN_CACHE * self::COST_INDEX_SYNC_INTERVAL_SECONDS;

    private const int SECONDS_PER_HOUR = 3600;
    private const int SYNC_INTERVALS_KEPT_IN_CACHE = 3;
    private const int ADJUSTED_PRICE_SYNC_INTERVAL_SECONDS = 24 * self::SECONDS_PER_HOUR;
    private const int COST_INDEX_SYNC_INTERVAL_SECONDS = 2 * self::SECONDS_PER_HOUR;
    private const string ADJUSTED_PRICE_PREFIX = 'esi_adjusted_price_';
    private const string COST_INDEX_PREFIX = 'esi_cost_index_';

    public static function adjustedPrice(int $typeId): string
    {
        return self::ADJUSTED_PRICE_PREFIX . $typeId;
    }

    public static function costIndex(int $solarSystemId, string $activity): string
    {
        return self::COST_INDEX_PREFIX . $solarSystemId . '_' . $activity;
    }
}
