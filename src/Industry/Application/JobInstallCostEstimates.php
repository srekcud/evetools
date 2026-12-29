<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Isk;

readonly class JobInstallCostEstimates
{
    public function __construct(
        private AdjustedPrices $adjustedPrices,
        private SystemCostIndices $costIndices,
        private JobInstallCostEstimator $estimator,
    ) {
    }

    /**
     * @param list<array{materialTypeId: int, quantity: int}> $materials
     *
     * @return array{cost: ?float, unknownReason: ?string, missingAdjustedPriceTypeIds: list<int>}
     */
    public function estimate(
        array $materials,
        int $runs,
        int $solarSystemId,
        ActivityKind $activity,
        ?float $facilityTaxPercent,
        ?ProductionStructure $structure = null,
    ): array {
        $adjustedPrices = array_map(
            static fn (Isk $adjustedPrice): float => $adjustedPrice->amount,
            $this->adjustedPrices->adjustedPricesOf(array_column($materials, 'materialTypeId')),
        );
        $costIndex = $this->costIndices->costIndexOf($solarSystemId, $activity);

        return $this->estimator->estimate($materials, $adjustedPrices, $costIndex, $runs, $activity, $facilityTaxPercent, $structure);
    }
}
