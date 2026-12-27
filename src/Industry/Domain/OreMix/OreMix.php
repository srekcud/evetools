<?php

declare(strict_types=1);

namespace App\Industry\Domain\OreMix;

final readonly class OreMix
{
    /**
     * @param array<int, int> $lotsByOreTypeId
     * @param array<int, int> $directQuantityByTypeId
     * @param array<int, int> $surplusByTypeId
     */
    public function __construct(
        public array $lotsByOreTypeId,
        public array $directQuantityByTypeId,
        public array $surplusByTypeId,
        public float $totalCost,
    ) {
    }
}
