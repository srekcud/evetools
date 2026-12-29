<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MarketPriceHistory;

final readonly class MarketHistorySeries
{
    /**
     * @param MarketPriceHistory[] $entries
     */
    public function __construct(
        public array $entries,
        public bool $refreshFailed,
    ) {
    }
}
