<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

final readonly class SellForecast
{
    /**
     * @param list<ForecastedProduct>         $products
     * @param list<UndeclaredConsumptionLine> $undeclaredConsumption
     */
    public function __construct(
        public ?SellStructure $sellStructure,
        public array $products,
        public ?float $structureNetRevenue,
        public ?float $jitaNetRevenue,
        public int $structureUnknownProductCount,
        public int $jitaUnknownProductCount,
        public ?float $remainingCost = null,
        public int $remainingCostUnknownLineCount = 0,
        public ?float $structureProfit = null,
        public ?float $jitaProfit = null,
        public array $undeclaredConsumption = [],
        public ?float $undeclaredConsumptionValue = 0.0,
        public ?float $structureTransportCost = null,
        public ?float $jitaTransportCost = null,
        public int $structureTransportUnknownProductCount = 0,
        public int $jitaTransportUnknownProductCount = 0,
    ) {
    }
}
