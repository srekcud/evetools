<?php

declare(strict_types=1);

namespace App\Service\Planetary;

use App\Entity\PlanetaryColony;
use App\Entity\PlanetaryPin;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\PlanetSchematicRepository;
use App\Repository\Sde\PlanetSchematicTypeRepository;
use App\Service\JitaMarketService;
use App\Service\TypeNameResolver;

/**
 * Calculates PI production output and ISK value.
 *
 * PI Tiers:
 *   P0 = Raw materials (extractor output)
 *   P1 = Basic processed (from P0, cycle_time typically 1800s)
 *   P2 = Refined commodities (from P1, cycle_time typically 3600s)
 *   P3 = Specialized commodities (from P2, cycle_time typically 3600s)
 *   P4 = Advanced commodities (from P3+P1, cycle_time typically 21600s)
 */
class PlanetaryProductionCalculator
{
    private const SECONDS_PER_DAY = 86400;
    private const DAYS_PER_MONTH = 30;
    private const MAX_RESOLUTION_PASSES = 6;

    // PI market group IDs in EVE SDE
    private const MARKET_GROUP_P1 = 1334; // Basic Commodities
    private const MARKET_GROUP_P2 = 1335; // Refined Commodities
    private const MARKET_GROUP_P3 = 1336; // Specialized Commodities
    private const MARKET_GROUP_P4 = 1337; // Advanced Commodities

    public function __construct(
        private readonly PlanetSchematicRepository $schematicRepository,
        private readonly PlanetSchematicTypeRepository $schematicTypeRepository,
        private readonly InvTypeRepository $invTypeRepository,
        private readonly TypeNameResolver $typeNameResolver,
        private readonly JitaMarketService $jitaMarketService,
        private readonly ExtractorYieldCalculator $extractorYield,
    ) {
    }

    /**
     * Calculate total estimated daily ISK from all active colonies.
     *
     * @param PlanetaryColony[] $colonies
     */
    public function calculateTotalDailyIsk(array $colonies): float
    {
        $production = $this->calculateProduction($colonies);

        return $production['totalDailyIsk'];
    }

    /**
     * Calculate production breakdown by tier.
     *
     * @param PlanetaryColony[] $colonies
     * @return array{tiers: list<array<string, mixed>>, totalDailyIsk: float, totalMonthlyIsk: float}
     */
    public function calculateProduction(array $colonies, ?int $periodDays = null): array
    {
        $production = $this->productionOf($colonies, $periodDays);

        return [
            'tiers' => $production['tiers'],
            'totalDailyIsk' => round($production['totalDailyIsk'], 2),
            'totalMonthlyIsk' => round($production['totalDailyIsk'] * self::DAYS_PER_MONTH, 2),
        ];
    }

    /**
     * @param PlanetaryColony[] $colonies
     * @return array<int, float>
     */
    public function sellableDailyQuantities(array $colonies, ?int $periodDays = null): array
    {
        $consumptionByType = [];
        $inputsByOutputType = [];
        $outputsByType = $this->aggregateOutputs($colonies, $this->schematicTypeRepository->getSchematicMap(), $consumptionByType, $inputsByOutputType, $periodDays);

        $sellable = [];
        foreach ($outputsByType as $typeId => $dailyQuantity) {
            $dailySellable = $dailyQuantity - ($consumptionByType[$typeId] ?? 0.0);
            if ($dailySellable > 0.0) {
                $sellable[$typeId] = $dailySellable;
            }
        }

        return $sellable;
    }

    /**
     * @param PlanetaryColony[] $colonies
     */
    public function calculatePeriodIsk(array $colonies, int $days): float
    {
        return round($this->productionOf($colonies, $days)['totalDailyIsk'] * $days, 2);
    }

    /**
     * @param PlanetaryColony[] $colonies
     * @return array{tiers: list<array<string, mixed>>, totalDailyIsk: float}
     */
    private function productionOf(array $colonies, ?int $periodDays): array
    {
        $schematicMap = $this->schematicTypeRepository->getSchematicMap();

        /** @var array<int, float> $consumptionByType */
        $consumptionByType = [];
        /** @var array<int, array<int, float>> $inputsByOutputType */
        $inputsByOutputType = [];
        $outputsByType = $this->aggregateOutputs($colonies, $schematicMap, $consumptionByType, $inputsByOutputType, $periodDays);

        if (empty($outputsByType)) {
            return ['tiers' => [], 'totalDailyIsk' => 0.0];
        }

        // Resolve type names and prices (include input types for name resolution)
        $allInputTypeIds = [];
        foreach ($inputsByOutputType as $inputs) {
            foreach ($inputs as $inputTypeId => $consumed) {
                $allInputTypeIds[$inputTypeId] = true;
            }
        }
        $typeIds = array_unique(array_merge(array_keys($outputsByType), array_keys($allInputTypeIds)));
        $prices = $this->jitaMarketService->getPrices($typeIds);

        // Build tier breakdown
        $tierData = [];
        $totalDailyIsk = 0.0;

        foreach ($outputsByType as $typeId => $dailyQty) {
            $tier = $this->classifyTier($typeId);
            $typeName = $this->resolveTypeName($typeId);
            $unitPrice = $prices[$typeId] ?? null;
            $dailyConsumed = $consumptionByType[$typeId] ?? 0.0;
            $dailyConsumedInternally = min($dailyQty, $dailyConsumed);
            $dailySellableQty = max(0.0, $dailyQty - $dailyConsumed);
            $dailyIsk = $unitPrice !== null ? $dailySellableQty * $unitPrice : 0.0;
            $totalDailyIsk += $dailyIsk;

            if (!isset($tierData[$tier])) {
                $tierData[$tier] = [
                    'tier' => $tier,
                    'label' => $this->getTierLabel($tier),
                    'items' => [],
                    'dailyIskValue' => 0.0,
                ];
            }

            // Build supply chain inputs for this item
            $inputs = [];
            if (isset($inputsByOutputType[$typeId])) {
                foreach ($inputsByOutputType[$typeId] as $inputTypeId => $dailyConsumed) {
                    $inputs[] = [
                        'typeId' => $inputTypeId,
                        'typeName' => $this->resolveTypeName($inputTypeId),
                        'dailyConsumed' => round($dailyConsumed, 2),
                        'dailyProduced' => round($outputsByType[$inputTypeId] ?? 0.0, 2),
                        'delta' => round(
                            ($outputsByType[$inputTypeId] ?? 0.0) - ($consumptionByType[$inputTypeId] ?? 0.0),
                            2,
                        ),
                    ];
                }
            }

            $tierData[$tier]['items'][] = [
                'typeId' => $typeId,
                'typeName' => $typeName,
                'dailyQuantity' => round($dailyQty, 2),
                'dailyConsumedInternally' => round($dailyConsumedInternally, 2),
                'dailySellableQuantity' => round($dailySellableQty, 2),
                'unitPrice' => $unitPrice,
                'dailyIskValue' => round($dailyIsk, 2),
                'inputs' => $inputs,
            ];
            $tierData[$tier]['dailyIskValue'] += $dailyIsk;
        }

        // Sort tiers and round values
        ksort($tierData);
        foreach ($tierData as &$tier) {
            $tier['dailyIskValue'] = round($tier['dailyIskValue'], 2);
            usort($tier['items'], fn ($a, $b) => $b['dailyIskValue'] <=> $a['dailyIskValue']);
        }
        unset($tier);

        return ['tiers' => array_values($tierData), 'totalDailyIsk' => $totalDailyIsk];
    }

    /**
     * Aggregate the effective daily outputs of extractors and factories across colonies.
     * A factory only runs on what its colony supplies or stocks, so outputs and
     * consumptions are scaled by the run rate of each factory.
     *
     * @param PlanetaryColony[]                                                                          $colonies
     * @param array<int, array{inputs: array<int, int>, output: array{typeId: int, quantity: int}|null}> $schematicMap
     * @param array<int, float>                                                                          &$consumptionByType  Global daily consumption per input typeId (populated by reference)
     * @param array<int, array<int, float>>                                                              &$inputsByOutputType Per output typeId, daily consumption of each input typeId (populated by reference)
     * @return array<int, float> typeId => daily quantity
     */
    private function aggregateOutputs(
        array $colonies,
        array $schematicMap,
        array &$consumptionByType,
        array &$inputsByOutputType,
        ?int $periodDays,
    ): array {
        $outputsByType = [];
        $now = new \DateTimeImmutable();

        foreach ($colonies as $colony) {
            $producers = $this->producersOf($colony, $schematicMap, $now, $periodDays);

            $runRates = $this->resolveRunRates($producers, $colony->getStockByType(), $periodDays);

            foreach ($producers as $index => $producer) {
                $typeId = $producer['typeId'];
                $runRate = $runRates[$index];
                $outputsByType[$typeId] = ($outputsByType[$typeId] ?? 0.0) + $producer['quantity'] * $runRate;

                foreach ($producer['inputs'] as $inputTypeId => $fullRateConsumed) {
                    $dailyConsumed = $fullRateConsumed * $runRate;
                    $consumptionByType[$inputTypeId] = ($consumptionByType[$inputTypeId] ?? 0.0) + $dailyConsumed;
                    $inputsByOutputType[$typeId][$inputTypeId] = ($inputsByOutputType[$typeId][$inputTypeId] ?? 0.0) + $dailyConsumed;
                }
            }
        }

        return $outputsByType;
    }

    /**
     * Days the stock of a colony keeps its factories running at full rate: the smallest ratio, over the
     * inputs the colony does not produce enough of itself, between the stock and the daily shortfall.
     * Null when the colony has no factory or produces every input itself.
     */
    public function calculateAutonomyDays(PlanetaryColony $colony): ?float
    {
        $producers = $this->producersOf($colony, $this->schematicTypeRepository->getSchematicMap(), new \DateTimeImmutable());
        $stock = $colony->getStockByType();
        $runRates = $this->resolveRunRates($producers, $stock);

        $demand = [];
        $supply = [];
        foreach ($producers as $index => $producer) {
            $supply[$producer['typeId']] = ($supply[$producer['typeId']] ?? 0.0) + $producer['quantity'] * $runRates[$index];
            foreach ($producer['inputs'] as $inputTypeId => $fullRateConsumed) {
                $demand[$inputTypeId] = ($demand[$inputTypeId] ?? 0.0) + $fullRateConsumed;
            }
        }

        $autonomyDays = null;
        foreach ($demand as $inputTypeId => $dailyDemand) {
            $dailyShortfall = $dailyDemand - ($supply[$inputTypeId] ?? 0.0);
            if ($dailyShortfall <= 0.0) {
                continue;
            }
            $days = ($stock[$inputTypeId] ?? 0) / $dailyShortfall;
            $autonomyDays = $autonomyDays === null ? $days : min($autonomyDays, $days);
        }

        return $autonomyDays === null ? null : round($autonomyDays, 2);
    }

    /**
     * @param array<int, array<string, mixed>> $schematicMap
     * @return list<array{typeId: int, quantity: float, inputs: array<int, float>}>
     */
    private function producersOf(PlanetaryColony $colony, array $schematicMap, \DateTimeImmutable $now, ?int $periodDays = null): array
    {
        $producers = [];
        foreach ($colony->getPins() as $pin) {
            $producer = $this->calculatePinDailyOutput($pin, $schematicMap, $now, $periodDays);
            if ($producer !== null) {
                $producers[] = $producer;
            }
        }

        return $producers;
    }

    /**
     * @param list<array{typeId: int, quantity: float, inputs: array<int, float>}> $producers
     * @param array<int, int>                                                      $stock
     * @return list<float> run rate between 0 and 1 of each producer
     */
    private function resolveRunRates(array $producers, array $stock, ?int $periodDays = null): array
    {
        $demand = [];
        foreach ($producers as $producer) {
            foreach ($producer['inputs'] as $inputTypeId => $fullRateConsumed) {
                $demand[$inputTypeId] = ($demand[$inputTypeId] ?? 0.0) + $fullRateConsumed;
            }
        }

        $runRates = array_fill(0, count($producers), 1.0);
        for ($pass = 0; $pass < self::MAX_RESOLUTION_PASSES; ++$pass) {
            $supply = [];
            foreach ($producers as $index => $producer) {
                $supply[$producer['typeId']] = ($supply[$producer['typeId']] ?? 0.0) + $producer['quantity'] * $runRates[$index];
            }

            $nextRunRates = [];
            foreach ($producers as $producer) {
                $runRate = 1.0;
                foreach (array_keys($producer['inputs']) as $inputTypeId) {
                    $supplyCoverage = ($supply[$inputTypeId] ?? 0.0) / $demand[$inputTypeId];
                    $coverage = match (true) {
                        !isset($stock[$inputTypeId]) => min(1.0, $supplyCoverage),
                        $periodDays === null => 1.0,
                        default => min(1.0, $supplyCoverage + $stock[$inputTypeId] / ($demand[$inputTypeId] * $periodDays)),
                    };
                    $runRate = min($runRate, $coverage);
                }
                $nextRunRates[] = $runRate;
            }

            if ($nextRunRates === $runRates) {
                break;
            }
            $runRates = $nextRunRates;
        }

        return $runRates;
    }

    /**
     * Calculate the full-rate daily output of a single pin and, for a factory, the daily inputs it needs.
     *
     * @param array<int, array<string, mixed>> $schematicMap
     * @return array{typeId: int, quantity: float, inputs: array<int, float>}|null
     */
    private function calculatePinDailyOutput(PlanetaryPin $pin, array $schematicMap, \DateTimeImmutable $now, ?int $periodDays = null): ?array
    {
        // Extractors: use cycle time and qty per cycle (only if still active)
        if ($pin->isExtractor()) {
            $productTypeId = $pin->getExtractorProductTypeId();
            $cycleTime = $pin->getExtractorCycleTime();
            $qtyPerCycle = $pin->getExtractorQtyPerCycle();

            if ($productTypeId === null || $cycleTime === null || $cycleTime <= 0 || $qtyPerCycle === null) {
                return null;
            }

            // Only count active extractors
            $expiry = $pin->getExpiryTime();
            if ($expiry !== null && $expiry < $now) {
                return null;
            }

            $dailyQty = $this->extractorYield->programDailyAverage($qtyPerCycle, $cycleTime, $pin->getInstallTime(), $expiry);
            if ($dailyQty === null) {
                return null;
            }

            if ($periodDays !== null && $expiry !== null) {
                $daysLeft = ($expiry->getTimestamp() - $now->getTimestamp()) / self::SECONDS_PER_DAY;
                $dailyQty *= min(1.0, $daysLeft / $periodDays);
            }

            return ['typeId' => $productTypeId, 'quantity' => $dailyQty, 'inputs' => []];
        }

        // Factories: use schematic cycle time
        if ($pin->isFactory()) {
            $schematicId = $pin->getSchematicId();
            if ($schematicId === null || !isset($schematicMap[$schematicId])) {
                return null;
            }

            $schematic = $this->schematicRepository->findBySchematicId($schematicId);
            if ($schematic === null) {
                return null;
            }

            $output = $schematicMap[$schematicId]['output'] ?? null;
            if ($output === null) {
                return null;
            }

            $cycleTime = $schematic->getCycleTime();
            if ($cycleTime <= 0) {
                return null;
            }

            $cyclesPerDay = self::SECONDS_PER_DAY / $cycleTime;
            $inputs = [];
            foreach ($schematicMap[$schematicId]['inputs'] ?? [] as $inputTypeId => $inputQty) {
                $inputs[$inputTypeId] = $inputQty * $cyclesPerDay;
            }

            return ['typeId' => $output['typeId'], 'quantity' => $output['quantity'] * $cyclesPerDay, 'inputs' => $inputs];
        }

        return null;
    }

    /**
     * Classify a type into a PI tier based on its market group hierarchy.
     * P0 = raw materials (no market group match), P1-P4 by market group.
     */
    private function classifyTier(int $typeId): string
    {
        return $this->findProductTier($typeId) ?? 'P0';
    }

    public function findProductTier(int $typeId): ?string
    {
        $type = $this->invTypeRepository->find($typeId);
        if ($type === null) {
            return null;
        }

        $current = $type->getMarketGroup();
        $depth = 0;
        while ($current !== null && $depth < 10) {
            $tier = match ($current->getMarketGroupId()) {
                self::MARKET_GROUP_P1 => 'P1',
                self::MARKET_GROUP_P2 => 'P2',
                self::MARKET_GROUP_P3 => 'P3',
                self::MARKET_GROUP_P4 => 'P4',
                default => null,
            };
            if ($tier !== null) {
                return $tier;
            }

            $current = $current->getParentGroup();
            $depth++;
        }

        return null;
    }

    private function getTierLabel(string $tier): string
    {
        return match ($tier) {
            'P0' => 'Raw Materials',
            'P1' => 'Basic Commodities',
            'P2' => 'Refined Commodities',
            'P3' => 'Specialized Commodities',
            'P4' => 'Advanced Commodities',
            default => 'Unknown',
        };
    }

    private function resolveTypeName(int $typeId): ?string
    {
        return $this->typeNameResolver->findName($typeId);
    }
}
