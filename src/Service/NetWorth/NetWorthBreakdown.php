<?php

declare(strict_types=1);

namespace App\Service\NetWorth;

final readonly class NetWorthBreakdown
{
    public function __construct(
        public int $characterCount,
        public int $inventoryCharactersSynced,
        public int $inventoryCharactersNeverSynced,
        public float $inventoryValue,
        public int $inventoryUnpricedTypeCount,
        public float $sellOrdersValue,
        public float $buyOrdersValue,
    ) {
    }
}
