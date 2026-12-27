<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Cost;

final readonly class OreMixOreLine
{
    public function __construct(
        public int $typeId,
        public string $typeName,
        public int $lots,
        public int $quantity,
        public ?float $volume,
        public Cost $deliveredCost,
        public SourcingSide $market,
        public bool $structureFallback,
    ) {
    }
}
