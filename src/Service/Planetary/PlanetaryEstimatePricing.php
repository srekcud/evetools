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
        $value = 0.0;
        foreach ($quantities as $typeId => $quantity) {
            $price = $this->unitPrices[$typeId] ?? null;
            if ($price === null) {
                continue;
            }
            $value += $quantity * ($this->feeRate === null ? $price : $price * (1.0 - $this->feeRate));
        }

        return $value;
    }

    /**
     * @param array<int, float> $quantities
     */
    public function unpricedTypeCount(array $quantities): int
    {
        $unpriced = 0;
        foreach ($quantities as $typeId => $quantity) {
            if ($quantity > 0.0 && ($this->unitPrices[$typeId] ?? null) === null) {
                ++$unpriced;
            }
        }

        return $unpriced;
    }
}
