<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class CostIndexRise
{
    public const float ALERT_THRESHOLD_RATIO = 0.5;

    public static function exceedsAlertThreshold(float $previousCostIndex, float $currentCostIndex): bool
    {
        return $previousCostIndex > 0.0
            && $currentCostIndex > $previousCostIndex * (1.0 + self::ALERT_THRESHOLD_RATIO);
    }
}
