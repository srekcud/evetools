<?php

declare(strict_types=1);

namespace App\Service\Market;

final readonly class AverageDailyVolume
{
    private const VOLUME_HISTORY_DAYS = 30;

    /**
     * @param list<array{date: string, order_count: int, volume: int, lowest: float, highest: float, average: float}> $history
     */
    public function averageDailyVolume(array $history): float
    {
        if (empty($history)) {
            return 0.0;
        }

        $recentHistory = \array_slice($history, -self::VOLUME_HISTORY_DAYS);
        $count = count($recentHistory);

        if ($count === 0) {
            return 0.0;
        }

        $totalVolume = 0;
        foreach ($recentHistory as $day) {
            $totalVolume += $day['volume'];
        }

        return round((float) $totalVolume / $count, 2);
    }
}
