<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Cost;

final readonly class OreMixDirectLine
{
    public function __construct(
        public int $typeId,
        public int $quantity,
        public Cost $deliveredCost,
        public SourcingSide $market,
    ) {
    }
}
