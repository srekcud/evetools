<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\BlueprintCatalog;

readonly class InventionCostPerRun
{
    public const string NO_DECRYPTOR_NAME = 'No Decryptor';
    public const string UNKNOWN_REASON_MISSING_PROBABILITY = 'missing_invention_probability';
    public const string UNKNOWN_REASON_MISSING_MARKET_PRICE = 'missing_market_price';
    public const string UNKNOWN_REASON_RELIC_NOT_CHOSEN = 'relic_not_chosen';

    public function __construct(
        private InventionCatalog $inventions,
        private BlueprintCatalog $blueprints,
        private JitaSellPrices $sellPrices,
        private JobInstallCostEstimates $installCosts,
    ) {
    }

    /**
     * @return array{cost: ?float, unknownReason: ?string}
     */
    public function of(int $t2TypeId, int $solarSystemId, ?float $facilityTaxPercent, ?ProductionStructure $structure, ?int $sourceBlueprintTypeId = null): array
    {
        return ['cost' => null, 'unknownReason' => null];
    }
}
