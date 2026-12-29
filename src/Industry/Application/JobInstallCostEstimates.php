<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\ActivityKind;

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
        return ['cost' => null, 'unknownReason' => null, 'missingAdjustedPriceTypeIds' => []];
    }
}
