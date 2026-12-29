<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Esi;

final readonly class EsiCostIndexCacheKeys
{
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
