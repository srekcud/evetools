<?php

declare(strict_types=1);

namespace App\Service\Market;

final readonly class AverageDailyVolume
{
    /**
     * @param list<array{date: string, order_count: int, volume: int, lowest: float, highest: float, average: float}> $history
     */
    public function averageDailyVolume(array $history): float
    {
        return 0.0;
    }
}
