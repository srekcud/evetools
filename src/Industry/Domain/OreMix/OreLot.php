<?php

declare(strict_types=1);

namespace App\Industry\Domain\OreMix;

final readonly class OreLot
{
    /**
     * @param array<int, float> $mineralsPerLot minerals obtained from one reprocessing lot, yield already applied
     */
    public function __construct(
        public int $oreTypeId,
        public int $lotSize,
        public array $mineralsPerLot,
        public float $costPerLot,
    ) {
    }
}
