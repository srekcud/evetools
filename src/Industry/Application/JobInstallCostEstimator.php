<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\ActivityKind;

final readonly class JobInstallCostEstimator
{
    public const string UNKNOWN_REASON_MISSING_COST_INDEX = 'missing_cost_index';
    public const string UNKNOWN_REASON_MISSING_ADJUSTED_PRICE = 'missing_adjusted_price';
    public const string UNKNOWN_REASON_MISSING_FACILITY_TAX = 'missing_facility_tax';

    /**
     * @param list<array{materialTypeId: int, quantity: int}> $materials
     * @param array<int, float> $adjustedPrices
     *
     * @return array{cost: ?float, unknownReason: ?string, missingAdjustedPriceTypeIds: list<int>}
     */
    public function estimate(
        array $materials,
        array $adjustedPrices,
        ?float $costIndex,
        int $runs,
        ActivityKind $activity,
        ?float $facilityTaxPercent,
        ?ProductionStructure $structure = null,
    ): array {
        return ['cost' => null, 'unknownReason' => null, 'missingAdjustedPriceTypeIds' => []];
    }
}
