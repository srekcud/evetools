<?php

declare(strict_types=1);

namespace App\Service\Industry;

use App\Entity\User;
use App\Enum\IndustryActivityType;
use App\Industry\Application\AdjustedPrices;
use App\Industry\Application\CourierHub;
use App\Industry\Application\InventedProducts;
use App\Industry\Application\InventionCostPerRun;
use App\Industry\Application\JobInstallCostEstimator;
use App\Industry\Application\SystemCostIndices;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\CharacterSkills;
use App\Industry\Domain\InventionOutcome;
use App\Industry\Domain\Isk;
use App\Industry\Domain\MissingSkillsRule;
use App\Industry\Domain\SkillCoverage;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedStructureRepository;
use App\Repository\IndustryBpcPriceRepository;
use App\Repository\Sde\IndustryActivityMaterialRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivitySkillRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Industry\ContractSales\ContractSalesAnalyzer;
use App\Service\Industry\ContractSales\ContractSalesIndicators;
use App\Service\Industry\ContractSales\ContractSalesReader;
use App\Service\Industry\SalesFees\SalesFees;
use App\Service\JitaMarketService;
use App\Service\StructureMarketService;
use App\Service\TypeNameResolver;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Batch scans all manufacturable/reactable products to rank by profit margin.
 * Optimized for bulk processing: single queries for products, materials, prices.
 */
class BatchProfitScannerService
{
    /**
     * Category filter definitions.
     * Each entry maps to SDE categoryId, groupId constraints, or activity filters.
     *
     * @var array<string, array<string, mixed>>
     */
    public const CATEGORIES = [
        'all' => [],
        't1_ships' => ['categoryId' => 6, 'excludeT2' => true],
        't2_ships' => ['categoryId' => 6, 'onlyT2' => true],
        'capitals' => ['categoryId' => 6, 'capitalOnly' => true],
        't1_modules' => ['categoryId' => 7, 'excludeT2' => true],
        't2_modules' => ['categoryId' => 7, 'onlyT2' => true],
        'ammo_charges' => ['categoryId' => 8],
        'drones' => ['categoryId' => 18],
        'rigs' => ['categoryId' => 7, 'rigGroupIds' => self::RIG_GROUP_IDS],
        'components' => ['categoryId' => 17],
        'reactions' => ['activityId' => 11],
    ];

    public const UNKNOWN_REASON_MISSING_MATERIAL_PRICE = 'missing_material_price';
    public const UNKNOWN_REASON_MISSING_SALE_PRICE = 'missing_sale_price';
    public const UNKNOWN_REASON_MISSING_VOLUME = 'missing_volume';
    public const UNKNOWN_REASON_MISSING_DAILY_VOLUME = 'missing_daily_volume';
    public const UNKNOWN_REASON_MISSING_SALES_FEES = 'missing_sales_fees';

    private const CAPITAL_GROUP_IDS = [
        30,   // Titan
        485,  // Dreadnought
        513,  // Freighter
        547,  // Carrier
        659,  // Supercarrier
        883,  // Capital Industrial Ship
        902,  // Jump Freighter
        1538, // Force Auxiliary
    ];

    private const RIG_GROUP_IDS = [773, 774, 775, 776, 777, 778, 786, 787];

    /**
     * Standard packaged volumes for ships by group ID.
     * Ships in EVE have much smaller packaged volumes than assembled volumes.
     * The SDE only stores assembled volume, so we need this lookup.
     *
     * @var array<int, int>
     */
    private const SHIP_PACKAGED_VOLUMES = [
        // Frigates & variants (2,500 m3)
        25 => 2_500,     // Frigate
        324 => 2_500,    // Assault Frigate
        830 => 2_500,    // Covert Ops
        831 => 2_500,    // Interceptor
        834 => 2_500,    // Stealth Bomber
        893 => 2_500,    // Electronic Attack Ship
        1527 => 2_500,   // Logistics Frigate
        // Destroyers & variants (5,000 m3)
        420 => 5_000,    // Destroyer
        541 => 5_000,    // Interdictor
        1305 => 5_000,   // Tactical Destroyer
        1534 => 5_000,   // Command Destroyer
        // Cruisers & variants (10,000 m3)
        26 => 10_000,    // Cruiser
        358 => 10_000,   // Heavy Assault Cruiser
        832 => 10_000,   // Force Recon Ship
        833 => 10_000,   // Combat Recon Ship
        894 => 10_000,   // Heavy Interdiction Cruiser
        906 => 10_000,   // Combat Battlecruiser
        963 => 10_000,   // Strategic Cruiser
        1972 => 10_000,  // Flag Cruiser
        // Battlecruisers & variants (15,000 m3)
        419 => 15_000,   // Combat Battlecruiser
        540 => 15_000,   // Command Ship
        // Battleships & variants (50,000 m3)
        27 => 50_000,    // Battleship
        898 => 50_000,   // Black Ops
        900 => 50_000,   // Marauder
        // Industrials (20,000 m3)
        28 => 20_000,    // Industrial
        380 => 20_000,   // Transport Ship
        1202 => 20_000,  // Blockade Runner
        // Mining ships
        463 => 3_750,    // Mining Barge
        543 => 50_000,   // Exhumer
        // Capitals
        485 => 1_300_000,   // Dreadnought
        547 => 1_300_000,   // Carrier
        1538 => 1_300_000,  // Force Auxiliary
        883 => 1_000_000,   // Capital Industrial Ship
        513 => 1_000_000,   // Freighter
        902 => 1_000_000,   // Jump Freighter
        659 => 1_300_000,   // Supercarrier
        30 => 10_000_000,   // Titan
    ];

    private const string VENUE_CONTRACTS = 'contracts';
    private const int ASSUMED_RUNS = 1;
    private const int ASSUMED_T1_MATERIAL_EFFICIENCY = 10;
    private const int ASSUMED_T1_TIME_EFFICIENCY = 20;
    private const int REACTION_TIME_EFFICIENCY = 0;

    public function __construct(
        private readonly IndustryActivityProductRepository $productRepository,
        private readonly IndustryActivityMaterialRepository $materialRepository,
        private readonly JitaMarketService $jitaMarketService,
        private readonly StructureMarketService $structureMarketService,
        private readonly AdjustedPrices $adjustedPrices,
        private readonly SystemCostIndices $systemCostIndices,
        private readonly JobInstallCostEstimator $jobInstallCostEstimator,
        private readonly TypeNameResolver $typeNameResolver,
        private readonly EntityManagerInterface $entityManager,
        private readonly CachedStructureRepository $cachedStructureRepository,
        private readonly MapSolarSystemRepository $solarSystemRepository,
        private readonly InventedProducts $inventedProducts,
        private readonly InventionCostPerRun $inventionCostPerRun,
        private readonly IndustryBpcPriceRepository $bpcPriceRepository,
        private readonly IndustryActivitySkillRepository $activitySkillRepository,
        private readonly CachedCharacterSkillRepository $characterSkillRepository,
        private readonly FacilityTaxResolver $facilityTaxResolver,
        private readonly ContractSalesReader $contractSalesReader,
    ) {
    }

    /**
     * Scan all manufacturable products and return ranked profit data.
     *
     * A product with a material lacking a Jita price has an unknown cost: materialCost, marginPercent,
     * profitPerUnit and iskPerDay are null, unknownReason and missingPriceTypeIds explain why.
     * Products with a known cost are ranked first, by iskPerDay descending.
     *
     * @return list<array{typeId: int, typeName: string|null, groupName: string, categoryLabel: string, marginPercent: float|null, profitPerUnit: float|null, dailyVolume: float|null, iskPerDay: float|null, materialCost: float|null, importCost: float|null, exportCost: float|null, sellPrice: float|null, meUsed: int, activityType: string, isFactionBlueprint: bool, bpcCostPerRun: float|null, hasAllSkills: bool, missingSkillCount: int, unknownSkillCount: int, unknownSkillCount: int, unknownReason: string|null, unknownReasonStructureId: string|null, missingPriceTypeIds: list<int>, blueprintTypeId: int, outputPerRun: int, unitCost: float|null, teUsed: int, priceSources: array{materials: array{market: string, side: string, method: string, coveragePercent: ?float}, sale: array{market: string, side: string, method: string, coveragePercent: ?float}, assumptions: array{runs: int, materialEfficiency: int}}}>
     */
    public function scan(
        ?string $category,
        ?float $minMarginPercent,
        ?float $minDailyVolume,
        string $sellVenue,
        ?int $structureId,
        int $solarSystemId,
        ?SalesFees $salesFees,
        CourierHub $courierHub,
        ?User $user,
        int $reactionSolarSystemId,
        SellQuoteReading $sellQuoteReading = SellQuoteReading::WithEsiFallback,
    ): array {
        // 1. Fetch all manufacturable products
        $allProducts = $this->productRepository->findAllManufacturableProducts();

        if (empty($allProducts)) {
            return [];
        }

        // 2. Identify T2 products (those with an invention activity_id=8 path)
        $t2ProductIds = $this->inventedProducts->among($this->manufacturedProductTypeIds($allProducts));

        // 3. Load type metadata (group, category, volume) for filtering
        $productTypeIds = array_map(fn (array $p) => $p['productTypeId'], $allProducts);
        $typeMetadata = $this->loadTypeMetadata($productTypeIds);

        // 4. Filter by category early to reduce work
        $filteredProducts = $this->filterByCategory($allProducts, $category ?? 'all', $t2ProductIds, $typeMetadata);

        if (empty($filteredProducts)) {
            return [];
        }

        // 4b. Load user BPC prices and detect faction blueprints
        $bpcPrices = $user !== null ? $this->bpcPriceRepository->findByUserIndexed($user) : [];

        $manufacturingBpIds = [];
        foreach ($filteredProducts as $product) {
            if ($product['activityId'] === IndustryActivityType::Manufacturing->value) {
                $manufacturingBpIds[] = $product['blueprintTypeId'];
            }
        }
        $factionBlueprintIds = $this->productRepository->findFactionBlueprintIds($manufacturingBpIds);

        // 4c. Load user character skills and blueprint skill requirements
        $userSkillsByCharacter = [];
        $requiredSkillsByBlueprint = [];
        if ($user !== null) {
            foreach ($user->getCharacters() as $character) {
                $skills = $this->characterSkillRepository->findAllSkillsForCharacter($character);
                // Index by skillId => level (int)
                $charSkills = [];
                foreach ($skills as $skillId => $skill) {
                    $charSkills[$skillId] = $skill->getLevel();
                }
                $userSkillsByCharacter[] = [] === $charSkills ? CharacterSkills::neverSynchronised() : CharacterSkills::synchronised($charSkills);
            }

            $allBpIds = array_unique(array_map(fn (array $p) => $p['blueprintTypeId'], $filteredProducts));
            $mfgBpIds = [];
            $rxnBpIds = [];
            foreach ($filteredProducts as $p) {
                if ($p['activityId'] === IndustryActivityType::Manufacturing->value) {
                    $mfgBpIds[] = $p['blueprintTypeId'];
                } else {
                    $rxnBpIds[] = $p['blueprintTypeId'];
                }
            }
            $mfgSkills = $this->activitySkillRepository->findSkillsForBlueprints(array_unique($mfgBpIds), IndustryActivityType::Manufacturing->value);
            $rxnSkills = $this->activitySkillRepository->findSkillsForBlueprints(array_unique($rxnBpIds), IndustryActivityType::Reaction->value);
            $requiredSkillsByBlueprint = $mfgSkills + $rxnSkills;
        }

        // 5. Bulk-fetch materials for all remaining blueprints
        $blueprintTypeIds = array_unique(array_map(fn (array $p) => $p['blueprintTypeId'], $filteredProducts));
        $activityIds = [IndustryActivityType::Manufacturing->value, IndustryActivityType::Reaction->value];
        $materialsByBlueprint = $this->materialRepository->findMaterialsForBlueprints($blueprintTypeIds, $activityIds);

        // 6. Collect all unique type IDs needed for pricing
        $allTypeIds = [];
        foreach ($filteredProducts as $product) {
            $allTypeIds[$product['productTypeId']] = true;
        }
        foreach ($materialsByBlueprint as $materials) {
            foreach ($materials as $mat) {
                $allTypeIds[$mat['materialTypeId']] = true;
            }
        }
        $uniqueTypeIds = array_keys($allTypeIds);

        // 6b. Load volumes for material types (for import cost calculation)
        $materialTypeIds = [];
        foreach ($materialsByBlueprint as $materials) {
            foreach ($materials as $mat) {
                $materialTypeIds[$mat['materialTypeId']] = true;
            }
        }
        $materialVolumes = $this->loadTypeVolumes(array_keys($materialTypeIds));

        // 7. Batch prices
        $isJitaSale = $sellVenue !== 'structure' && $sellVenue !== self::VENUE_CONTRACTS;
        $quotes = $this->weightedQuotesFor($filteredProducts, $materialsByBlueprint, $t2ProductIds, $isJitaSale, $sellQuoteReading);

        // Structure prices if needed
        $structurePrices = [];
        if ($sellVenue === 'structure' && $structureId !== null) {
            $productTypeIdsForStructure = array_map(fn (array $p) => $p['productTypeId'], $filteredProducts);
            $structurePrices = $this->structureMarketService->getLowestSellPrices($structureId, $productTypeIdsForStructure);
        }

        $contractIndicators = [];
        if ($sellVenue === self::VENUE_CONTRACTS && $structureId !== null) {
            $contractRegionId = $this->resolveStructureRegionId($structureId);
            if ($contractRegionId !== null) {
                $contractIndicators = $this->contractSalesReader->indicatorsFor($contractRegionId, new \DateTimeImmutable());
            }
        }

        // 8. Batch daily volumes — use sell region if structure, else The Forge (Jita)
        $productTypeIdsFiltered = array_map(fn (array $p) => $p['productTypeId'], $filteredProducts);

        if ($sellVenue === self::VENUE_CONTRACTS) {
            $dailyVolumes = array_map(
                static fn (ContractSalesIndicators $indicators): float => $indicators->soldQuantity / (float) ContractSalesAnalyzer::WINDOW_DAYS,
                $contractIndicators,
            );
        } elseif ($sellVenue === 'structure' && $structureId !== null) {
            $volumeRegionId = $this->resolveStructureRegionId($structureId);
            $dailyVolumes = $volumeRegionId !== null
                ? $this->jitaMarketService->getCachedDailyVolumesForRegion($volumeRegionId, $productTypeIdsFiltered)
                : [];
        } else {
            $dailyVolumes = $this->jitaMarketService->getCachedDailyVolumes($productTypeIdsFiltered);
        }

        // 9. Resolve type names
        $typeNames = $this->typeNameResolver->findNames($uniqueTypeIds);

        // 10. Pre-load adjusted prices for all materials (avoids ~20K-35K individual Redis calls)
        $allMaterialTypeIds = [];
        foreach ($materialsByBlueprint as $materials) {
            foreach ($materials as $mat) {
                $allMaterialTypeIds[$mat['materialTypeId']] = true;
            }
        }
        $adjustedPrices = array_map(
            static fn (Isk $adjustedPrice): float => $adjustedPrice->amount,
            $this->adjustedPrices->adjustedPricesOf(array_keys($allMaterialTypeIds)),
        );

        // Pre-load cost indices once (one solar system per activity for all products)
        $manufacturingCostIndex = $this->systemCostIndices->costIndexOf($solarSystemId, ActivityKind::Manufacturing);
        $reactionCostIndex = $this->systemCostIndices->costIndexOf($reactionSolarSystemId, ActivityKind::Reaction);
        $manufacturingStructure = $this->facilityTaxResolver->structureFor($user, $solarSystemId, ActivityKind::Manufacturing);
        $reactionStructure = $this->facilityTaxResolver->structureFor($user, $reactionSolarSystemId, ActivityKind::Reaction);
        $manufacturingFacilityTax = FacilityTaxResolver::percentOf($manufacturingStructure);
        $reactionFacilityTax = FacilityTaxResolver::percentOf($reactionStructure);

        $inventedProductTypeIds = array_values(array_filter($productTypeIdsFiltered, static fn (int $typeId): bool => isset($t2ProductIds[$typeId])));
        if ([] !== $inventedProductTypeIds) {
            $this->inventionCostPerRun->preload($inventedProductTypeIds);
        }

        // 11. Calculate profit for each product
        $results = [];
        foreach ($filteredProducts as $product) {
            $typeId = $product['productTypeId'];
            $blueprintTypeId = $product['blueprintTypeId'];
            $outputPerRun = $product['outputPerRun'];
            $activityId = $product['activityId'];
            $isT2 = isset($t2ProductIds[$typeId]);
            $isReaction = $activityId === IndustryActivityType::Reaction->value;

            $me = self::assumedMaterialEfficiency($isT2, $isReaction);

            $activityType = $isReaction ? 'reaction' : 'manufacturing';

            // Material cost (1 run) and material volume (for import cost)
            $materials = $materialsByBlueprint[$blueprintTypeId] ?? [];
            $materialCost = 0.0;
            $materialVolume = 0.0;
            $missingPriceTypeIds = [];
            $partialMaterialCoveragePercents = [];
            foreach ($materials as $mat) {
                $adjustedQty = self::materialQuantityOf($mat['quantity'], $isReaction, $me);
                $unitPrice = $quotes->unitPriceOf($mat['materialTypeId'], $adjustedQty);
                if ($unitPrice === null) {
                    $missingPriceTypeIds[$mat['materialTypeId']] = true;
                } else {
                    $materialCost += $adjustedQty * $unitPrice;
                    $partialPercent = PriceSource::partialPercentOf($quotes->coverageOf($mat['materialTypeId'], $adjustedQty));
                    if ($partialPercent !== null) {
                        $partialMaterialCoveragePercents[] = $partialPercent;
                    }
                }
                $unitVolume = $materialVolumes[$mat['materialTypeId']] ?? null;
                $materialVolume = $unitVolume === null || $materialVolume === null ? null : $materialVolume + $adjustedQty * $unitVolume;
            }

            // Import cost: transport materials from Jita to production site
            $productionSolarSystemId = $isReaction ? $reactionSolarSystemId : $solarSystemId;
            $importCost = $this->transportCost($materialVolume, $courierHub, $productionSolarSystemId);

            $costIndex = $isReaction ? $reactionCostIndex : $manufacturingCostIndex;
            $facilityTax = $isReaction ? $reactionFacilityTax : $manufacturingFacilityTax;
            $jobInstallEstimate = $this->jobInstallCostEstimator->estimate($materials, $adjustedPrices, $costIndex, 1, $isReaction ? ActivityKind::Reaction : ActivityKind::Manufacturing, $facilityTax, $isReaction ? $reactionStructure : $manufacturingStructure);
            $jobInstallCost = $jobInstallEstimate['cost'];

            // Export cost: only when selling remotely (Jita), not at local structure
            $exportCost = 0.0;
            if ($sellVenue !== 'structure' && $sellVenue !== self::VENUE_CONTRACTS) {
                $exportVolume = $this->getExportVolume($typeId, $typeMetadata);
                $exportCost = $this->transportCost($exportVolume, $courierHub, $productionSolarSystemId);
            }

            $totalCost = $materialCost;
            if ($importCost !== null) {
                $totalCost += $importCost;
            }
            if ($exportCost !== null) {
                $totalCost += $exportCost;
            }
            if ($jobInstallCost !== null) {
                $totalCost += $jobInstallCost;
            }

            // Add BPC cost if the user has set a manual price for this blueprint
            $bpcCostPerRun = $bpcPrices[$blueprintTypeId] ?? null;
            if ($bpcCostPerRun !== null) {
                $totalCost += $bpcCostPerRun;
            }

            // Sell price based on venue
            $saleUnitPrice = $isJitaSale ? $quotes->unitPriceOf($typeId, $outputPerRun) : null;
            $saleCoverage = $isJitaSale ? $quotes->coverageOf($typeId, $outputPerRun) : null;
            $sellPrice = match ($sellVenue) {
                'structure' => $structureId !== null ? ($structurePrices[$typeId] ?? null) : null,
                self::VENUE_CONTRACTS => ($contractIndicators[$typeId] ?? null)?->medianSoldUnitPrice,
                default => $saleUnitPrice,
            };

            $isMaterialCostUnknown = $missingPriceTypeIds !== [];
            $isTransportCostUnknown = $importCost === null || $exportCost === null;
            $isCostUnknown = $isMaterialCostUnknown || $jobInstallCost === null || $isTransportCostUnknown;

            $isSalePriceUnknown = $sellPrice === null;

            $isInventionCostUnknown = false;
            $inventionUnknownReason = null;
            if ($isT2 && !$isSalePriceUnknown && !$isCostUnknown) {
                $inventionCost = $this->inventionCostPerRun->of($typeId, $solarSystemId, $manufacturingFacilityTax, $manufacturingStructure);
                if ($inventionCost['cost'] === null) {
                    $isInventionCostUnknown = true;
                    $inventionUnknownReason = $inventionCost['unknownReason'];
                    $isCostUnknown = true;
                } else {
                    $totalCost += $inventionCost['cost'];
                }
            }

            if (($sellPrice !== null && $sellPrice <= 0.0) || (!$isCostUnknown && $totalCost <= 0.0)) {
                continue;
            }

            $dailyVolume = $dailyVolumes[$typeId] ?? null;

            // A cost summing an unknown material price is unknown: so are the margins derived from it
            $netProfitPerUnit = null;
            $marginPercent = null;
            $iskPerDay = null;
            $feeRate = match (true) {
                $sellVenue === self::VENUE_CONTRACTS => 0.0,
                $salesFees !== null => $salesFees->brokerFeeRate + $salesFees->salesTaxRate,
                default => null,
            };
            if ($sellPrice !== null && !$isCostUnknown && $feeRate !== null) {
                // Apply broker + sales tax to sell price
                $fees = $sellPrice * $feeRate;
                $netSellPrice = $sellPrice - $fees;
                $netProfitPerUnit = ($netSellPrice * $outputPerRun - $totalCost) / $outputPerRun;
                $marginPercent = ($netProfitPerUnit * $outputPerRun / $totalCost) * 100;
                $iskPerDay = $dailyVolume !== null ? $netProfitPerUnit * $dailyVolume : null;
            }

            // Apply filters — an unknown margin never satisfies a minimum margin
            if ($minMarginPercent !== null && ($marginPercent === null || $marginPercent < $minMarginPercent)) {
                continue;
            }
            if ($minDailyVolume !== null && ($dailyVolume === null || $dailyVolume < $minDailyVolume)) {
                continue;
            }

            $meta = $typeMetadata[$typeId] ?? null;
            $categoryLabel = $this->resolveCategoryLabel($isT2, $isReaction, $meta);

            $unknownReason = match (true) {
                $isSalePriceUnknown => self::UNKNOWN_REASON_MISSING_SALE_PRICE,
                $isMaterialCostUnknown => self::UNKNOWN_REASON_MISSING_MATERIAL_PRICE,
                $jobInstallCost === null => $jobInstallEstimate['unknownReason'],
                $isInventionCostUnknown => $inventionUnknownReason,
                $isTransportCostUnknown => self::UNKNOWN_REASON_MISSING_VOLUME,
                $feeRate === null => self::UNKNOWN_REASON_MISSING_SALES_FEES,
                $dailyVolume === null => self::UNKNOWN_REASON_MISSING_DAILY_VOLUME,
                default => null,
            };
            $unknownReasonStructureId = $unknownReason === JobInstallCostEstimator::UNKNOWN_REASON_MISSING_FACILITY_TAX
                ? ($isReaction ? $reactionStructure : $manufacturingStructure)?->id
                : null;

            $skillCoverage = $this->skillCoverageOf($blueprintTypeId, $requiredSkillsByBlueprint, $userSkillsByCharacter);

            $results[] = [
                'typeId' => $typeId,
                'typeName' => $typeNames[$typeId] ?? null,
                'groupName' => $meta['groupName'] ?? '',
                'categoryLabel' => $categoryLabel,
                'marginPercent' => $marginPercent !== null ? round($marginPercent, 2) : null,
                'profitPerUnit' => $netProfitPerUnit !== null ? round($netProfitPerUnit, 2) : null,
                'dailyVolume' => $dailyVolume,
                'iskPerDay' => $iskPerDay !== null ? round($iskPerDay, 2) : null,
                'materialCost' => $isMaterialCostUnknown ? null : round($materialCost, 2),
                'importCost' => $importCost !== null ? round($importCost, 2) : null,
                'exportCost' => $exportCost !== null ? round($exportCost, 2) : null,
                'sellPrice' => $sellPrice !== null ? round($sellPrice, 2) : null,
                'meUsed' => $me,
                'activityType' => $activityType,
                'isFactionBlueprint' => isset($factionBlueprintIds[$blueprintTypeId]),
                'bpcCostPerRun' => $bpcCostPerRun,
                'hasAllSkills' => null === $skillCoverage || $skillCoverage->isCovered(),
                'missingSkillCount' => null === $skillCoverage ? 0 : $skillCoverage->knownMissingCount(),
                'unknownSkillCount' => null === $skillCoverage ? 0 : $skillCoverage->unknownCount(),
                'unknownReason' => $unknownReason,
                'unknownReasonStructureId' => $unknownReasonStructureId,
                'missingPriceTypeIds' => array_keys($missingPriceTypeIds),
                'contractSales' => $this->contractSalesOf($sellVenue === self::VENUE_CONTRACTS ? ($contractIndicators[$typeId] ?? null) : null),
                'blueprintTypeId' => $blueprintTypeId,
                'outputPerRun' => $outputPerRun,
                'unitCost' => $isCostUnknown ? null : round($totalCost / $outputPerRun, 2),
                'teUsed' => match (true) {
                    $isReaction => self::REACTION_TIME_EFFICIENCY,
                    $isT2 => InventionOutcome::BASE_TIME_EFFICIENCY,
                    default => self::ASSUMED_T1_TIME_EFFICIENCY,
                },
                'priceSources' => [
                    'materials' => PriceSource::jitaSellWeighted($partialMaterialCoveragePercents === [] ? null : min($partialMaterialCoveragePercents))->toArray(),
                    'sale' => (match ($sellVenue) {
                        'structure' => PriceSource::structureSellLowest(),
                        self::VENUE_CONTRACTS => PriceSource::contractsSellMedian(),
                        default => PriceSource::jitaSellWeighted(PriceSource::partialPercentOf($saleCoverage)),
                    })->toArray(),
                    'assumptions' => ['runs' => self::ASSUMED_RUNS, 'materialEfficiency' => $me],
                ],
            ];
        }

        // Known cost first, then by iskPerDay descending
        usort($results, static fn (array $a, array $b) => [$a['iskPerDay'] === null, $b['iskPerDay']] <=> [$b['iskPerDay'] === null, $a['iskPerDay']]);

        return $results;
    }

    /**
     * @param list<array{blueprintTypeId: int, productTypeId: int, outputPerRun: int, activityId: int}> $products
     * @param array<int, list<array{materialTypeId: int, quantity: int}>> $materialsByBlueprint
     * @param array<int, mixed> $t2ProductIds
     */
    private function weightedQuotesFor(array $products, array $materialsByBlueprint, array $t2ProductIds, bool $isJitaSale, SellQuoteReading $sellQuoteReading): WeightedSellQuotes
    {
        $requests = [];
        foreach ($products as $product) {
            $isReaction = $product['activityId'] === IndustryActivityType::Reaction->value;
            $me = self::assumedMaterialEfficiency(isset($t2ProductIds[$product['productTypeId']]), $isReaction);
            foreach ($materialsByBlueprint[$product['blueprintTypeId']] ?? [] as $mat) {
                $quantity = self::materialQuantityOf($mat['quantity'], $isReaction, $me);
                $requests[] = ['typeId' => $mat['materialTypeId'], 'quantity' => $quantity];
            }
            if ($isJitaSale) {
                $requests[] = ['typeId' => $product['productTypeId'], 'quantity' => $product['outputPerRun']];
            }
        }

        return WeightedSellQuotes::read($this->jitaMarketService, $requests, $sellQuoteReading);
    }

    /**
     * @param list<array{blueprintTypeId: int, productTypeId: int, outputPerRun: int, activityId: int}> $products
     *
     * @return list<int>
     */
    private function manufacturedProductTypeIds(array $products): array
    {
        $manufacturedProductTypeIds = [];
        foreach ($products as $product) {
            if ($product['activityId'] === IndustryActivityType::Manufacturing->value) {
                $manufacturedProductTypeIds[] = $product['productTypeId'];
            }
        }

        return $manufacturedProductTypeIds;
    }

    private static function assumedMaterialEfficiency(bool $isT2, bool $isReaction): int
    {
        return match (true) {
            $isT2 => InventionOutcome::BASE_MATERIAL_EFFICIENCY,
            $isReaction => 0,
            default => self::ASSUMED_T1_MATERIAL_EFFICIENCY,
        };
    }

    private static function materialQuantityOf(int $baseQuantity, bool $isReaction, int $materialEfficiency): int
    {
        return MaterialQuantityFormula::forJob($baseQuantity, self::ASSUMED_RUNS, $isReaction ? 0 : $materialEfficiency, 0.0, 0.0);
    }

    /**
     * Load type metadata (groupId, groupName, categoryId, volume) for filtering.
     *
     * @param int[] $typeIds
     * @return array<int, array{groupId: int, groupName: string, categoryId: int, volume: float|null}>
     */
    private function loadTypeMetadata(array $typeIds): array
    {
        if (empty($typeIds)) {
            return [];
        }

        $conn = $this->entityManager->getConnection();
        $placeholders = implode(',', array_fill(0, count($typeIds), '?'));

        $sql = <<<SQL
            SELECT t.type_id, g.group_id, g.group_name, c.category_id, t.volume
            FROM sde_inv_types t
            JOIN sde_inv_groups g ON g.group_id = t.group_id
            JOIN sde_inv_categories c ON c.category_id = g.category_id
            WHERE t.type_id IN ({$placeholders})
        SQL;

        $rows = $conn->fetchAllAssociative($sql, array_values($typeIds));

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['type_id']] = [
                'groupId' => (int) $row['group_id'],
                'groupName' => (string) $row['group_name'],
                'categoryId' => (int) $row['category_id'],
                'volume' => $row['volume'] !== null ? (float) $row['volume'] : null,
            ];
        }

        return $result;
    }

    /**
     * Filter products by category definition.
     *
     * @param list<array{blueprintTypeId: int, productTypeId: int, outputPerRun: int, activityId: int}> $products
     * @param array<int, true> $t2ProductIds
     * @param array<int, array{groupId: int, groupName: string, categoryId: int, volume: float|null}> $typeMetadata
     * @return list<array{blueprintTypeId: int, productTypeId: int, outputPerRun: int, activityId: int}>
     */
    private function filterByCategory(array $products, string $categoryKey, array $t2ProductIds, array $typeMetadata): array
    {
        $categoryDef = self::CATEGORIES[$categoryKey] ?? [];

        if (empty($categoryDef)) {
            return $products;
        }

        return array_values(array_filter($products, function (array $product) use ($categoryDef, $t2ProductIds, $typeMetadata): bool {
            $typeId = $product['productTypeId'];
            $meta = $typeMetadata[$typeId] ?? null;
            $isT2 = isset($t2ProductIds[$typeId]);

            // Filter by activity
            if (isset($categoryDef['activityId']) && $product['activityId'] !== $categoryDef['activityId']) {
                return false;
            }

            // Filter by category
            if (isset($categoryDef['categoryId']) && $meta !== null && $meta['categoryId'] !== $categoryDef['categoryId']) {
                return false;
            }

            // Filter by rig group IDs
            if (isset($categoryDef['rigGroupIds']) && $meta !== null && !in_array($meta['groupId'], $categoryDef['rigGroupIds'], true)) {
                return false;
            }

            // T2 filtering
            if (isset($categoryDef['excludeT2']) && $isT2) {
                return false;
            }
            if (isset($categoryDef['onlyT2']) && !$isT2) {
                return false;
            }

            // Capital filtering (group ID-based)
            if (isset($categoryDef['capitalOnly'])) {
                if ($meta === null || !in_array($meta['groupId'], self::CAPITAL_GROUP_IDS, true)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * @return array{estimatedSales: int, sellThroughRate: ?float, medianDaysToSell: ?float, confidence: string}|null
     */
    private function contractSalesOf(?ContractSalesIndicators $indicators): ?array
    {
        if ($indicators === null) {
            return null;
        }

        return [
            'estimatedSales' => $indicators->estimatedSales,
            'sellThroughRate' => $indicators->sellThroughRate,
            'medianDaysToSell' => $indicators->medianDaysToSell,
            'confidence' => $indicators->confidence->value,
        ];
    }

    /**
     * Resolve a human-readable category label for display.
     * Labels match the frontend CATEGORY_OPTIONS for client-side filtering.
     *
     * @param array{groupId: int, groupName: string, categoryId: int, volume: float|null}|null $meta
     */
    private function resolveCategoryLabel(bool $isT2, bool $isReaction, ?array $meta): string
    {
        if ($isReaction) {
            return 'Reaction';
        }

        if ($meta === null) {
            return $isT2 ? 'T2' : 'T1';
        }

        $categoryId = $meta['categoryId'];
        $groupId = $meta['groupId'];

        if (in_array($groupId, self::CAPITAL_GROUP_IDS, true)) {
            return 'Capitals';
        }

        if (in_array($groupId, self::RIG_GROUP_IDS, true)) {
            return 'Rigs';
        }

        return match ($categoryId) {
            6 => $isT2 ? 'T2 Ships' : 'T1 Ships',       // Ships
            7 => $isT2 ? 'T2 Modules' : 'T1 Modules',   // Modules (non-rig)
            8 => 'Ammo & Charges',                        // Charges
            17 => 'Components',                           // Components
            18 => 'Drones',                               // Drones
            default => $isT2 ? 'T2' : 'T1',
        };
    }

    /**
     * Resolve the region ID for a structure via CachedStructure -> MapSolarSystem.
     */
    private function resolveStructureRegionId(int $structureId): ?int
    {
        $structure = $this->cachedStructureRepository->findByStructureId($structureId);
        if ($structure === null || $structure->getSolarSystemId() === null) {
            return null;
        }

        $solarSystem = $this->solarSystemRepository->find($structure->getSolarSystemId());

        return $solarSystem?->getRegionId();
    }

    /**
     * Get the volume to use for export cost calculation.
     * Ships use packaged volume (much smaller than assembled), other items use SDE volume.
     *
     * @param array<int, array{groupId: int, groupName: string, categoryId: int, volume: float|null}> $typeMetadata
     */
    private function getExportVolume(int $typeId, array $typeMetadata): ?float
    {
        $meta = $typeMetadata[$typeId] ?? null;
        if ($meta === null) {
            return null;
        }

        // Ships (category 6): use packaged volume from lookup table
        if ($meta['categoryId'] === 6 && isset(self::SHIP_PACKAGED_VOLUMES[$meta['groupId']])) {
            return (float) self::SHIP_PACKAGED_VOLUMES[$meta['groupId']];
        }

        return $meta['volume'];
    }

    private function transportCost(?float $volume, CourierHub $courierHub, int $siteSolarSystemId): ?float
    {
        if ($courierHub->iskPerCubicMeterFromJita === 0.0 && $courierHub->jumpBridgeIskPerCubicMeter === 0.0) {
            return 0.0;
        }
        if (null === $volume) {
            return null;
        }

        return $courierHub->transportCostOf($volume, $siteSolarSystemId)->amount()->amount;
    }

    /**
     * @param array<int, list<array{skillId: int, level: int}>> $requiredSkillsByBlueprint
     * @param list<CharacterSkills> $userSkillsByCharacter
     */
    private function skillCoverageOf(int $blueprintTypeId, array $requiredSkillsByBlueprint, array $userSkillsByCharacter): ?SkillCoverage
    {
        $required = $requiredSkillsByBlueprint[$blueprintTypeId] ?? [];
        if ([] === $required) {
            return null;
        }

        return MissingSkillsRule::bestCoverage($required, $userSkillsByCharacter);
    }

    /**
     * Load volumes for type IDs from SDE.
     *
     * @param int[] $typeIds
     * @return array<int, float|null> typeId => volume, null when the SDE has none
     */
    private function loadTypeVolumes(array $typeIds): array
    {
        if (empty($typeIds)) {
            return [];
        }

        $conn = $this->entityManager->getConnection();
        $placeholders = implode(',', array_fill(0, count($typeIds), '?'));
        $sql = "SELECT type_id, volume FROM sde_inv_types WHERE type_id IN ({$placeholders})";
        $rows = $conn->fetchAllAssociative($sql, array_values($typeIds));

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['type_id']] = $row['volume'] !== null ? (float) $row['volume'] : null;
        }

        return $result;
    }
}
