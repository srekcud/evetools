<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Cost;
use App\Industry\Domain\Isk;
use App\Industry\Domain\MissingData;
use App\Industry\Domain\OreMix\MineralNeed;
use App\Industry\Domain\OreMix\OreLot;
use App\Industry\Domain\OreMix\OreMix;
use App\Industry\Domain\OreMix\OreMixSolver;
use App\Industry\Domain\Quantity;

final readonly class OreMixPlanner
{
    private const float PERCENT_DIVISOR = 100.0;

    public function __construct(
        private MaterialSourcingComparator $comparator,
        private ReprocessableOres $reprocessableOres,
        private JitaBuyPrices $jitaBuyPrices,
        private AdjustedPrices $adjustedPrices,
        private OreMixSolver $solver = new OreMixSolver(),
    ) {
    }

    /**
     * @param list<MaterialToSource> $minerals
     * @param array<int, float>      $yieldsBySkillTypeId reprocessing yield of each ore family, by ore processing skill typeId
     */
    public function plan(
        array $minerals,
        ?int $structureId,
        FavoriteSystems $favoriteSystems,
        ?int $structureSolarSystemId,
        array $yieldsBySkillTypeId,
        ?float $refineryTaxPercent,
    ): OreMixPlan {
        $mineralSourcings = $this->comparator->compare($minerals, $structureId, $favoriteSystems, $structureSolarSystemId);
        $mineralsPlan = new OreMixMineralsPlan(
            self::sumOf(array_map(static fn (MaterialSourcing $sourcing): Cost => $sourcing->selectedCost(), $mineralSourcings)),
            self::volumeOf($mineralSourcings),
        );

        if ([] === $minerals) {
            return new OreMixPlan($mineralsPlan, null, OreMixUnavailableReason::NoMineral, 0, []);
        }
        if ([] === $yieldsBySkillTypeId) {
            return new OreMixPlan($mineralsPlan, null, OreMixUnavailableReason::NoKnownYield, 0, []);
        }

        $ores = $this->reprocessableOres->yieldingAnyOf(array_map(static fn (MaterialToSource $mineral): int => $mineral->typeId, $minerals));
        $unknownFamilySkillTypeIds = self::unknownFamiliesOf($ores, $yieldsBySkillTypeId);
        $candidates = self::candidatesOf($ores, $minerals, $yieldsBySkillTypeId);

        [$solverOres, $unpricedOreCount] = $this->pricedOres($candidates, $structureId, $favoriteSystems, $structureSolarSystemId, $refineryTaxPercent);
        if ([] === $solverOres) {
            return new OreMixPlan($mineralsPlan, null, OreMixUnavailableReason::NoUsableOre, $unpricedOreCount, $unknownFamilySkillTypeIds);
        }

        $mix = $this->solver->solve($solverOres, self::needsOf($mineralSourcings));
        if (null === $mix) {
            return new OreMixPlan($mineralsPlan, null, OreMixUnavailableReason::UncoveredMineral, $unpricedOreCount, $unknownFamilySkillTypeIds);
        }

        $purchase = $this->purchaseOf($mix, $candidates, $minerals, $structureId, $favoriteSystems, $structureSolarSystemId, $refineryTaxPercent);

        return new OreMixPlan($mineralsPlan, $purchase, null, $unpricedOreCount, $unknownFamilySkillTypeIds);
    }

    /**
     * @param list<ReprocessableOre> $ores
     * @param array<int, float>      $yieldsBySkillTypeId
     *
     * @return list<int>
     */
    private static function unknownFamiliesOf(array $ores, array $yieldsBySkillTypeId): array
    {
        $skillTypeIds = [];
        foreach ($ores as $ore) {
            if (!\array_key_exists($ore->oreProcessingSkillTypeId, $yieldsBySkillTypeId)) {
                $skillTypeIds[$ore->oreProcessingSkillTypeId] = $ore->oreProcessingSkillTypeId;
            }
        }
        sort($skillTypeIds);

        return $skillTypeIds;
    }

    /**
     * @param list<ReprocessableOre> $ores
     * @param list<MaterialToSource> $minerals
     * @param array<int, float>      $yieldsBySkillTypeId
     *
     * @return array<int, OreMixCandidate> by ore typeId
     */
    private static function candidatesOf(array $ores, array $minerals, array $yieldsBySkillTypeId): array
    {
        $candidates = [];
        foreach ($ores as $ore) {
            if (!\array_key_exists($ore->oreProcessingSkillTypeId, $yieldsBySkillTypeId)) {
                continue;
            }
            $yield = $yieldsBySkillTypeId[$ore->oreProcessingSkillTypeId];
            $mineralsPerLot = array_map(static fn (int $quantity): float => $quantity * $yield, $ore->mineralQuantitiesPerLot);
            $covered = self::firstCoveredMineral($minerals, $mineralsPerLot);
            if (null === $covered) {
                continue;
            }
            $probeLots = max(1, (int) ceil($covered->quantity->value / $mineralsPerLot[$covered->typeId]));
            $candidates[$ore->typeId] = new OreMixCandidate($ore, $mineralsPerLot, $covered->consumedBy, $probeLots);
        }

        return $candidates;
    }

    /**
     * @param list<MaterialToSource> $minerals
     * @param array<int, float>      $mineralsPerLot
     */
    private static function firstCoveredMineral(array $minerals, array $mineralsPerLot): ?MaterialToSource
    {
        foreach ($minerals as $mineral) {
            if (\array_key_exists($mineral->typeId, $mineralsPerLot) && $mineralsPerLot[$mineral->typeId] > 0.0) {
                return $mineral;
            }
        }

        return null;
    }

    /**
     * @param array<int, OreMixCandidate> $candidates
     *
     * @return array{list<OreLot>, int}
     */
    private function pricedOres(array $candidates, ?int $structureId, FavoriteSystems $favoriteSystems, ?int $structureSolarSystemId, ?float $refineryTaxPercent): array
    {
        $probes = array_map(
            static fn (OreMixCandidate $candidate): MaterialToSource => new MaterialToSource(
                $candidate->ore->typeId,
                new Quantity($candidate->probeLots * $candidate->ore->lotSize),
                $candidate->consumedBy,
            ),
            array_values($candidates),
        );
        $sourcingsByTypeId = self::indexedByTypeId($this->comparator->compare($probes, $structureId, $favoriteSystems, $structureSolarSystemId));

        $solverOres = [];
        $unpricedOreCount = 0;
        foreach ($candidates as $candidate) {
            $deliveredCost = $sourcingsByTypeId[$candidate->ore->typeId]->bestCost();
            if (!$deliveredCost->isKnown()) {
                ++$unpricedOreCount;
                continue;
            }
            $solverOres[] = new OreLot(
                $candidate->ore->typeId,
                $candidate->ore->lotSize,
                $candidate->mineralsPerLot,
                $deliveredCost->amount()->amount / $candidate->probeLots + $this->knownRefineryTaxPerLot($candidate, $refineryTaxPercent),
            );
        }

        return [$solverOres, $unpricedOreCount];
    }

    private function knownRefineryTaxPerLot(OreMixCandidate $candidate, ?float $refineryTaxPercent): float
    {
        if (null === $refineryTaxPercent) {
            return 0.0;
        }

        $tax = 0.0;
        foreach ($candidate->mineralsPerLot as $mineralTypeId => $perLot) {
            $adjustedPrice = $this->adjustedPrices->adjustedPriceOf($mineralTypeId);
            if (null !== $adjustedPrice) {
                $tax += $perLot * $adjustedPrice->amount * $refineryTaxPercent / self::PERCENT_DIVISOR;
            }
        }

        return $tax;
    }

    /**
     * @param list<MaterialSourcing> $mineralSourcings
     *
     * @return list<MineralNeed>
     */
    private static function needsOf(array $mineralSourcings): array
    {
        return array_map(
            static function (MaterialSourcing $sourcing): MineralNeed {
                $cost = $sourcing->selectedCost();
                $quantity = $sourcing->quantity->value;

                return new MineralNeed(
                    $sourcing->typeId,
                    $quantity,
                    $cost->isKnown() && $quantity > 0 ? $cost->amount()->amount / $quantity : null,
                );
            },
            $mineralSourcings,
        );
    }

    /**
     * @param array<int, OreMixCandidate> $candidates
     * @param list<MaterialToSource>      $minerals
     */
    private function purchaseOf(
        OreMix $mix,
        array $candidates,
        array $minerals,
        ?int $structureId,
        FavoriteSystems $favoriteSystems,
        ?int $structureSolarSystemId,
        ?float $refineryTaxPercent,
    ): OreMixPurchase {
        $oreMaterials = [];
        foreach ($mix->lotsByOreTypeId as $oreTypeId => $lots) {
            $candidate = $candidates[$oreTypeId];
            $oreMaterials[] = new MaterialToSource($oreTypeId, new Quantity($lots * $candidate->ore->lotSize), $candidate->consumedBy);
        }
        $directMaterials = [];
        foreach ($minerals as $mineral) {
            $directQuantity = $mix->directQuantityByTypeId[$mineral->typeId] ?? null;
            if (null !== $directQuantity) {
                $directMaterials[] = new MaterialToSource($mineral->typeId, new Quantity($directQuantity), $mineral->consumedBy, $mineral->lineId, $mineral->chosenMarket);
            }
        }
        $sourcingsByTypeId = self::indexedByTypeId($this->comparator->compare([...$oreMaterials, ...$directMaterials], $structureId, $favoriteSystems, $structureSolarSystemId));

        $oreLines = [];
        foreach ($mix->lotsByOreTypeId as $oreTypeId => $lots) {
            $sourcing = $sourcingsByTypeId[$oreTypeId];
            $oreLines[] = new OreMixOreLine(
                $oreTypeId,
                $candidates[$oreTypeId]->ore->typeName,
                $lots,
                $sourcing->quantity->value,
                self::volumeOf([$sourcing]),
                $sourcing->bestCost(),
                $sourcing->side,
                $sourcing->structureFallback,
            );
        }
        $directLines = [];
        foreach ($directMaterials as $material) {
            $sourcing = $sourcingsByTypeId[$material->typeId];
            $directLines[] = new OreMixDirectLine($material->typeId, $sourcing->quantity->value, $sourcing->selectedCost(), $sourcing->market());
        }

        $refineryTax = null === $refineryTaxPercent ? null : $this->refineryTaxOf($mix->lotsByOreTypeId, $candidates, $refineryTaxPercent);
        $deliveredCost = self::sumOf([
            ...array_map(static fn (OreMixOreLine $line): Cost => $line->deliveredCost, $oreLines),
            ...array_map(static fn (OreMixDirectLine $line): Cost => $line->deliveredCost, $directLines),
            ...(null === $refineryTax ? [] : [$refineryTax]),
        ]);
        $surplusLines = $this->surplusLinesOf($mix->surplusByTypeId);
        $surplusValue = self::surplusValueOf($surplusLines);

        return new OreMixPurchase(
            $deliveredCost,
            self::volumeOf(array_map(static fn (MaterialToSource $material): MaterialSourcing => $sourcingsByTypeId[$material->typeId], [...$oreMaterials, ...$directMaterials])),
            $oreLines,
            $directLines,
            $surplusLines,
            null !== $refineryTax && $refineryTax->isKnown() ? $refineryTax->amount() : null,
            null === $refineryTaxPercent,
            $surplusValue,
            self::indicativeNetCostOf($deliveredCost, $surplusValue),
        );
    }

    /**
     * @param array<int, int>             $lotsByOreTypeId
     * @param array<int, OreMixCandidate> $candidates
     */
    private function refineryTaxOf(array $lotsByOreTypeId, array $candidates, float $refineryTaxPercent): Cost
    {
        $tax = 0.0;
        $missingAdjustedPrices = [];
        foreach ($lotsByOreTypeId as $oreTypeId => $lots) {
            foreach ($candidates[$oreTypeId]->mineralsPerLot as $mineralTypeId => $perLot) {
                $adjustedPrice = $this->adjustedPrices->adjustedPriceOf($mineralTypeId);
                if (null === $adjustedPrice) {
                    $missingAdjustedPrices[] = MissingData::adjustedPrice($mineralTypeId);
                    continue;
                }
                $tax += floor($lots * $perLot) * $adjustedPrice->amount * $refineryTaxPercent / self::PERCENT_DIVISOR;
            }
        }

        return [] === $missingAdjustedPrices ? Cost::known(new Isk($tax)) : Cost::unknown(...$missingAdjustedPrices);
    }

    /**
     * @param array<int, int> $surplusByTypeId
     *
     * @return list<OreMixSurplusLine>
     */
    private function surplusLinesOf(array $surplusByTypeId): array
    {
        ksort($surplusByTypeId);

        $lines = [];
        foreach ($surplusByTypeId as $typeId => $quantity) {
            $unitBuyPrice = $this->jitaBuyPrices->unitBuyPriceOf($typeId);
            $lines[] = new OreMixSurplusLine($typeId, $quantity, null === $unitBuyPrice ? null : new Isk($quantity * $unitBuyPrice->amount));
        }

        return $lines;
    }

    /**
     * @param list<OreMixSurplusLine> $surplusLines
     */
    private static function surplusValueOf(array $surplusLines): ?Isk
    {
        $total = 0.0;
        foreach ($surplusLines as $line) {
            if (null === $line->jitaBuyValue) {
                return null;
            }
            $total += $line->jitaBuyValue->amount;
        }

        return new Isk($total);
    }

    private static function indicativeNetCostOf(Cost $deliveredCost, ?Isk $surplusValue): ?Isk
    {
        if (null === $surplusValue || !$deliveredCost->isKnown()) {
            return null;
        }

        return new Isk(max(0.0, $deliveredCost->amount()->amount - $surplusValue->amount));
    }

    /**
     * @param list<Cost> $costs
     */
    private static function sumOf(array $costs): Cost
    {
        return array_reduce($costs, static fn (Cost $sum, Cost $cost): Cost => $sum->plus($cost), Cost::known(new Isk(0.0)));
    }

    /**
     * @param list<MaterialSourcing> $sourcings
     */
    private static function volumeOf(array $sourcings): ?float
    {
        $volume = 0.0;
        foreach ($sourcings as $sourcing) {
            if (null === $sourcing->volumePerUnit) {
                return null;
            }
            $volume += $sourcing->quantity->value * $sourcing->volumePerUnit;
        }

        return $volume;
    }

    /**
     * @param list<MaterialSourcing> $sourcings
     *
     * @return array<int, MaterialSourcing>
     */
    private static function indexedByTypeId(array $sourcings): array
    {
        $indexed = [];
        foreach ($sourcings as $sourcing) {
            $indexed[$sourcing->typeId] = $sourcing;
        }

        return $indexed;
    }
}
