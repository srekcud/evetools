<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Market;

use App\Industry\Application\MarketPrices;
use App\Industry\Application\WeightedPrice;
use App\Industry\Domain\Isk;
use App\Industry\Domain\OrderBookCoverage;
use App\Service\JitaMarketService;
use App\Service\MissingJitaPriceRefresher;

final readonly class CachedJitaMarketPrices implements MarketPrices
{
    public function __construct(
        private JitaMarketService $jitaMarketService,
        private MissingJitaPriceRefresher $missingPriceRefresher,
    ) {
    }

    public function unitPricesFor(array $quantitiesByTypeId): array
    {
        $wholeUnitsByTypeId = array_map(
            static fn (float $quantity): int => (int) ceil($quantity),
            $quantitiesByTypeId,
        );

        $unitPrices = [];
        $absentTypeIds = [];
        foreach ($this->jitaMarketService->getWeightedSellPrices($wholeUnitsByTypeId) as $typeId => $weightedPrice) {
            if (null === $weightedPrice) {
                $absentTypeIds[] = $typeId;

                continue;
            }
            if ($weightedPrice['coverage'] > 0.0) {
                $unitPrices[$typeId] = new WeightedPrice(new Isk($weightedPrice['weightedPrice']), new OrderBookCoverage($weightedPrice['coverage']));
            }
        }
        $this->missingPriceRefresher->request($absentTypeIds);

        return $unitPrices;
    }
}
