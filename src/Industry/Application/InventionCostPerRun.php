<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\RecipeMaterial;

readonly class InventionCostPerRun
{
    public const string NO_DECRYPTOR_NAME = 'No Decryptor';
    public const string UNKNOWN_REASON_MISSING_PROBABILITY = 'missing_invention_probability';
    public const string UNKNOWN_REASON_MISSING_MARKET_PRICE = 'missing_market_price';
    public const string UNKNOWN_REASON_RELIC_NOT_CHOSEN = 'relic_not_chosen';

    private const int ONE_JOB_RUN = 1;

    public function __construct(
        private InventionCatalog $inventions,
        private BlueprintCatalog $blueprints,
        private JitaSellPrices $sellPrices,
        private JobInstallCostEstimates $installCosts,
    ) {
    }

    /**
     * @param list<int> $t2TypeIds
     */
    public function preload(array $t2TypeIds): void
    {
        $this->inventions->preload($t2TypeIds);
    }

    /**
     * @return array{cost: ?float, unknownReason: ?string}
     */
    public function of(int $t2TypeId, int $solarSystemId, ?float $facilityTaxPercent, ?ProductionStructure $structure, ?int $sourceBlueprintTypeId = null): array
    {
        if (null === $sourceBlueprintTypeId && [] !== $this->inventions->relicsOf($t2TypeId)) {
            return ['cost' => null, 'unknownReason' => self::UNKNOWN_REASON_RELIC_NOT_CHOSEN];
        }

        $invention = $this->inventions->inventionOf($t2TypeId, $sourceBlueprintTypeId);
        if (null === $invention) {
            return ['cost' => null, 'unknownReason' => self::UNKNOWN_REASON_MISSING_PROBABILITY];
        }

        $baseProbability = $invention->baseProbability;
        if (null === $baseProbability) {
            return ['cost' => null, 'unknownReason' => self::UNKNOWN_REASON_MISSING_PROBABILITY];
        }

        $datacores = $invention->datacoresWithoutRelic();
        $sellPrices = $this->sellPrices->sellPricesOf(array_map(static fn (RecipeMaterial $datacore): int => $datacore->typeId, $datacores));
        $hasMissingMarketPrice = false;
        $datacoreCost = 0.0;
        foreach ($datacores as $datacore) {
            $unitPrice = $sellPrices[$datacore->typeId] ?? null;
            if (null === $unitPrice) {
                $hasMissingMarketPrice = true;
            } else {
                $datacoreCost += $unitPrice->amount * $datacore->baseQuantityPerRun->value;
            }
        }

        $copyEstimate = $this->installCosts->estimate(
            $this->manufacturingMaterialsOf($invention->t1ProductTypeId),
            self::ONE_JOB_RUN,
            $solarSystemId,
            ActivityKind::Copying,
            $facilityTaxPercent,
            $structure,
        );
        $inventionInstallEstimate = $this->installCosts->estimate(
            $this->manufacturingMaterialsOf($t2TypeId),
            self::ONE_JOB_RUN,
            $solarSystemId,
            ActivityKind::Invention,
            $facilityTaxPercent,
            $structure,
        );

        $copyCost = $copyEstimate['cost'];
        $inventionInstallCost = $inventionInstallEstimate['cost'];
        if ($hasMissingMarketPrice || null === $inventionInstallCost || null === $copyCost) {
            return [
                'cost' => null,
                'unknownReason' => $hasMissingMarketPrice
                    ? self::UNKNOWN_REASON_MISSING_MARKET_PRICE
                    : ($inventionInstallEstimate['unknownReason'] ?? $copyEstimate['unknownReason']),
            ];
        }

        $costPerAttempt = $datacoreCost + $copyCost + $inventionInstallCost;

        return ['cost' => $costPerAttempt / ($baseProbability * $invention->baseRuns->value), 'unknownReason' => null];
    }

    /**
     * @return list<array{materialTypeId: int, quantity: int}>
     */
    private function manufacturingMaterialsOf(?int $productTypeId): array
    {
        $recipe = null === $productTypeId ? null : $this->blueprints->recipeFor($productTypeId);
        if (null === $recipe) {
            return [];
        }

        return array_map(
            static fn (RecipeMaterial $material): array => ['materialTypeId' => $material->typeId, 'quantity' => $material->baseQuantityPerRun->value],
            $recipe->materials,
        );
    }
}
