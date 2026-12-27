<?php

declare(strict_types=1);

namespace App\Industry\Domain\OreMix;

final readonly class MineralNeed
{
    public function __construct(
        public int $typeId,
        public int $quantity,
        public ?float $directUnitCost,
    ) {
    }
}
