<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\EivMaterial;
use App\Industry\Domain\EstimatedItemValue;
use App\Industry\Domain\InstallCost;
use App\Industry\Domain\Isk;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;

final readonly class JobInstallCostEstimator
{
    public const string UNKNOWN_REASON_MISSING_COST_INDEX = 'missing_cost_index';
    public const string UNKNOWN_REASON_MISSING_ADJUSTED_PRICE = 'missing_adjusted_price';
    public const string UNKNOWN_REASON_MISSING_FACILITY_TAX = 'missing_facility_tax';

    private const float PERCENT = 100.0;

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
        if (!\in_array($activity, [ActivityKind::Manufacturing, ActivityKind::Reaction, ActivityKind::Invention, ActivityKind::Copying], true)) {
            throw new \InvalidArgumentException(sprintf('Unsupported install cost activity "%s".', $activity->name));
        }
        $materialTypeIds = array_column($materials, 'materialTypeId');
        $missingAdjustedPriceTypeIds = array_unique(array_diff($materialTypeIds, array_keys($adjustedPrices)));
        sort($missingAdjustedPriceTypeIds);

        if ($costIndex === null) {
            return ['cost' => null, 'unknownReason' => self::UNKNOWN_REASON_MISSING_COST_INDEX, 'missingAdjustedPriceTypeIds' => $missingAdjustedPriceTypeIds];
        }

        if ($missingAdjustedPriceTypeIds !== []) {
            return ['cost' => null, 'unknownReason' => self::UNKNOWN_REASON_MISSING_ADJUSTED_PRICE, 'missingAdjustedPriceTypeIds' => $missingAdjustedPriceTypeIds];
        }

        if ($facilityTaxPercent === null) {
            return ['cost' => null, 'unknownReason' => self::UNKNOWN_REASON_MISSING_FACILITY_TAX, 'missingAdjustedPriceTypeIds' => []];
        }

        $estimatedItemValue = EstimatedItemValue::of(
            new Runs($runs),
            array_map(
                static fn (array $material): EivMaterial => new EivMaterial(
                    $material['materialTypeId'],
                    new Quantity($material['quantity']),
                    new Isk($adjustedPrices[$material['materialTypeId']]),
                ),
                $materials,
            ),
        );
        $installCost = InstallCost::forJob(
            $activity,
            $estimatedItemValue,
            $costIndex,
            null === $structure ? Multiplier::one() : $structure->installCostMultiplierFor($activity),
            $facilityTaxPercent / self::PERCENT,
            false,
        );

        return [
            'cost' => $installCost->total->amount()->amount,
            'unknownReason' => null,
            'missingAdjustedPriceTypeIds' => [],
        ];
    }
}
