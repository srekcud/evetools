<?php

declare(strict_types=1);

namespace App\Service\Planetary;

final readonly class PlanetaryEstimatePricing
{
    /**
     * @param array<int, float|null> $unitPrices
     */
    public function __construct(
        public string $saleSource,
        public ?string $followedTemplateName,
        public ?float $feeRate,
        public array $unitPrices,
    ) {
    }

    /**
     * @param array<int, float> $quantities
     */
    public function valueOf(array $quantities): float
    {
        return 0.0;
    }

    /**
     * @param array<int, float> $quantities
     */
    public function unpricedTypeCount(array $quantities): int
    {
        return 0;
    }
}
