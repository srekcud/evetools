<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Cost;

final readonly class OreMixMineralsPlan
{
    public function __construct(
        public Cost $deliveredCost,
        public ?float $volume,
    ) {
    }
}
