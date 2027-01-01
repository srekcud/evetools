<?php

declare(strict_types=1);

namespace App\Service\Industry;

use App\Entity\IndustryStockpileImport;
use App\Entity\IndustryStockpileTarget;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Enum\IndustryActivityType;
use App\Exception\TypeMissingFromSdeException;
use App\Industry\Application\ProductionPlanning;
use App\Industry\Application\UserProductionStructures;
use App\Industry\Domain\Job;
use App\Repository\IndustryStockpileImportRepository;
use App\Repository\IndustryStockpileTargetRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Industry\Stock\AssetsReadState;
use App\Service\Industry\Stock\IncomingStock;
use App\Service\Industry\Stock\PersonalStockReader;
use App\Service\Industry\Stockpile\ItemsToStock;
use App\Service\Industry\Stockpile\ItemsToStockReader;
use App\Service\JitaMarketService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class StockpileService
{
    use PlansStockpileImports;

    private const string FINAL_PRODUCT_STAGE = 'final_product';
    private const int FULL_PERMILLE = 1000;
    private const float PERMILLE_PER_PERCENT = 10.0;
    private const float LOW_TARGET_PERCENT = 25.0;

    private const array EMPTY_STAGES = [
        'raw_material' => ['items' => [], 'totalValue' => 0.0, 'healthPercent' => 100.0],
        'intermediate' => ['items' => [], 'totalValue' => 0.0, 'healthPercent' => 100.0],
        'component' => ['items' => [], 'totalValue' => 0.0, 'healthPercent' => 100.0],
        'final_product' => ['items' => [], 'totalValue' => 0.0, 'healthPercent' => 100.0],
    ];

    public function __construct(
        private readonly IndustryStockpileTargetRepository $targetRepository,
        private readonly PersonalStockReader $personalStock,
        private readonly JitaMarketService $jitaMarketService,
        private readonly ProductionPlanning $productionPlanning,
        private readonly UserProductionStructures $userStructures,
        private readonly IndustryActivityProductRepository $activityProductRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly IndustryStockpileImportRepository $importRepository,
        private readonly StockpileStartingStockReducer $startingStockReducer,
        private readonly IndustryBlacklistService $blacklist,
    ) {
    }

    /**
     * Preview the import of a blueprint into stockpile targets.
     *
     * @return array{stages: array<string, list<array{typeId: int, typeName: string, quantity: int, unitPrice: float|null, priceSource: array{market: string, side: string, method: string, coveragePercent: ?float}|null}>>, totalItems: int, estimatedCost: float|null, missingPriceTypeIds: list<int>, priceSources: array{estimatedCost: array{market: string, side: string, method: string, coveragePercent: ?float}|null}}
     */
    public function previewImport(User $user, int $typeId, int $runs, int $me): array
    {
        return $this->previewOfTargets($this->stockpileTargetsOf($user, $typeId, $runs, $me));
    }

    /**
     * @return array{stages: array<string, list<array{typeId: int, typeName: string, quantity: int, unitPrice: float|null, priceSource: array{market: string, side: string, method: string, coveragePercent: ?float}|null}>>, totalItems: int, estimatedCost: float|null, missingPriceTypeIds: list<int>, priceSources: array{estimatedCost: array{market: string, side: string, method: string, coveragePercent: ?float}|null}}
     */
    public function previewItems(ItemsToStock $itemsToStock): array
    {
        return $this->previewOfTargets($this->finalProductTargetsOf($itemsToStock));
    }

    /**
     * @param array<int, array{typeName: string, quantity: int, stage: string}> $stockpileTargets
     *
     * @return array{stages: array<string, list<array{typeId: int, typeName: string, quantity: int, unitPrice: float|null, priceSource: array{market: string, side: string, method: string, coveragePercent: ?float}|null}>>, totalItems: int, estimatedCost: float|null, missingPriceTypeIds: list<int>, priceSources: array{estimatedCost: array{market: string, side: string, method: string, coveragePercent: ?float}|null}}
     */
    private function previewOfTargets(array $stockpileTargets): array
    {
        $quotes = WeightedSellQuotes::read($this->jitaMarketService, $this->quoteRequestsOfTargets($stockpileTargets));

        $stages = [
            'raw_material' => [],
            'intermediate' => [],
            'component' => [],
            'final_product' => [],
        ];

        $totalItems = 0;
        $estimatedCost = 0.0;
        $missingPriceTypeIds = [];
        $sources = [];

        foreach ($stockpileTargets as $matTypeId => $item) {
            $unitPrice = $quotes->unitPriceOf($matTypeId, $item['quantity']);
            $priceSource = $this->priceSourceOf($quotes, $matTypeId, $item['quantity']);
            $entry = [
                'typeId' => $matTypeId,
                'typeName' => $item['typeName'],
                'quantity' => $item['quantity'],
                'unitPrice' => $unitPrice,
                'priceSource' => $priceSource,
            ];
            $stages[$item['stage']][] = $entry;
            $totalItems++;
            $sources[] = $priceSource;
            if ($unitPrice !== null) {
                $estimatedCost += $item['quantity'] * $unitPrice;
            } elseif ($item['quantity'] > 0) {
                $missingPriceTypeIds[$matTypeId] = $matTypeId;
            }
        }

        sort($missingPriceTypeIds);

        return [
            'stages' => $stages,
            'totalItems' => $totalItems,
            'estimatedCost' => $missingPriceTypeIds === [] ? round($estimatedCost, 2) : null,
            'missingPriceTypeIds' => $missingPriceTypeIds,
            'priceSources' => ['estimatedCost' => $missingPriceTypeIds === [] ? $this->lowestCoverageSourceOf($sources) : null],
        ];
    }

    /**
     * Import targets from a blueprint production tree.
     *
     * @param string $mode 'replace' or 'merge'
     */
    public function importFromBlueprint(User $user, int $typeId, int $runs, int $me, string $mode): void
    {
        $stockpileTargets = $this->stockpileTargetsOf($user, $typeId, $runs, $me);

        if ($mode === 'replace') {
            $this->targetRepository->deleteAllForUser($user);
            $this->importRepository->deleteAllForUser($user);
            $this->entityManager->flush();
        }

        $this->entityManager->persist(new IndustryStockpileImport($user, $typeId, $runs, $me));

        foreach ($stockpileTargets as $matTypeId => $item) {
            if ($mode === 'merge') {
                $existing = $this->targetRepository->findByUserAndTypeId($user, $matTypeId);
                if ($existing !== null) {
                    $existing->setTargetQuantity($existing->getTargetQuantity() + $item['quantity']);
                    $existing->setUpdatedAt(new \DateTimeImmutable());
                    continue;
                }
            }

            $target = new IndustryStockpileTarget();
            $target->setUser($user);
            $target->setTypeId($matTypeId);
            $target->setTypeName($item['typeName']);
            $target->setTargetQuantity($item['quantity']);
            $target->setStage($item['stage']);
            $target->setSourceProductTypeId($typeId);
            $this->entityManager->persist($target);
        }

        $this->entityManager->flush();
    }

    /**
     * @param string $mode 'replace' or 'merge'
     *
     * @throws UnprocessableEntityHttpException
     */
    public function importItems(User $user, ItemsToStock $itemsToStock, string $mode): void
    {
        if ($itemsToStock->items === []) {
            throw new UnprocessableEntityHttpException('No item of the list could be read.');
        }

        if ($mode === 'replace') {
            $this->targetRepository->deleteAllForUser($user);
            $this->importRepository->deleteAllForUser($user);
            $this->entityManager->flush();
        }

        foreach ($itemsToStock->items as $item) {
            $existing = $mode === 'merge' ? $this->targetRepository->findByUserAndTypeId($user, $item['typeId']) : null;
            if ($existing !== null) {
                $quantity = $existing->getTargetQuantity() + $item['quantity'];
                if ($quantity > ItemsToStockReader::MAXIMUM_TARGET_QUANTITY) {
                    throw new UnprocessableEntityHttpException(\sprintf('%s would have a target above %d.', $item['typeName'], ItemsToStockReader::MAXIMUM_TARGET_QUANTITY));
                }
                $existing->setTargetQuantity($quantity);
                $existing->setUpdatedAt(new \DateTimeImmutable());
                continue;
            }

            $this->entityManager->persist(
                (new IndustryStockpileTarget())
                    ->setUser($user)
                    ->setTypeId($item['typeId'])
                    ->setTypeName($item['typeName'])
                    ->setTargetQuantity($item['quantity'])
                    ->setStage(self::FINAL_PRODUCT_STAGE),
            );
        }

        $this->entityManager->flush();
    }

    /**
     * Compute the full stockpile status with KPIs for a user.
     *
     * @return array{targetCount: int, assetsReadState: AssetsReadState|null, stages: array<string, array{items: list<array{id: string, typeId: int, typeName: string, targetQuantity: int, remainingTargetQuantity: int, stock: int, percent: float, status: string, unitPrice: float|null, stockValue: float|null, deficit: int, deficitCost: float|null, stage: string, sourceProductTypeId: int|null, inProduction: int, onSale: int, locations: list<array{locationId: int, locationName: string, systemName: string|null, quantity: int}>, suggestedProjectRuns: int|null, priceSources: array{stock: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null, deficit: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null}}>, totalValue: float|null, healthPercent: float}>, kpis: array{pipelineHealth: float, totalInvested: float|null, bottleneck: array<string, mixed>|null, estOutput: array{ready: int, total: int, readyNames: list<string>}}, shoppingList: list<array<string, mixed>>, importsWithoutPlan: list<int>, failedProducts: list<array{typeId: int, reason: string}>, missingPriceTypeIds: list<int>, priceSources: array{stockValue: array{market: string, side: string, method: string, coveragePercent: ?float}|null, deficitCost: array{market: string, side: string, method: string, coveragePercent: ?float}|null}}
     */
    public function getStockpileStatus(User $user, ?IncomingStock $incoming = null): array
    {
        $incoming ??= IncomingStock::none();
        $targets = $this->targetRepository->findByUser($user);

        if (empty($targets)) {
            return [
                'targetCount' => 0,
                'assetsReadState' => null,
                'stages' => self::EMPTY_STAGES,
                'kpis' => [
                    'pipelineHealth' => 100.0,
                    'totalInvested' => 0.0,
                    'bottleneck' => null,
                    'estOutput' => ['ready' => 0, 'total' => 0, 'readyNames' => []],
                ],
                'shoppingList' => [],
                'importsWithoutPlan' => [],
                'failedProducts' => [],
                'missingPriceTypeIds' => [],
                'priceSources' => ['stockValue' => null, 'deficitCost' => null],
            ];
        }

        $personalStock = $this->personalStock->of($user);
        $stockData = $personalStock->locationsByTypeId;
        $countedQuantities = array_map(fn (array $data) => $data['total'], $stockData);
        foreach ($incoming->typeIds() as $incomingTypeId) {
            $countedQuantities[$incomingTypeId] = ($countedQuantities[$incomingTypeId] ?? 0) + $incoming->unitsOf($incomingTypeId);
        }
        $startingStockReduction = $this->reduceTargetsByStartingStock($user, $targets, $countedQuantities);
        $remainingTargetQuantities = $startingStockReduction['remainingTargetQuantities'];
        $quotes = WeightedSellQuotes::read(
            $this->jitaMarketService,
            $this->statusQuoteRequests($targets, $countedQuantities, $remainingTargetQuantities),
        );

        // Build computed items grouped by stage
        $stageGroups = [];
        $allItems = [];
        $metCount = 0;
        $totalInvested = 0.0;
        $worstItem = null;
        $shoppingList = [];
        $missingPriceTypeIds = [];
        $stockSources = [];
        $deficitSources = [];

        foreach ($targets as $target) {
            $tid = $target->getTypeId();
            $stock = $countedQuantities[$tid] ?? 0;
            $remainingTargetQty = $remainingTargetQuantities[$tid];
            $percent = $remainingTargetQty > 0
                ? min(self::FULL_PERMILLE, intdiv($stock * self::FULL_PERMILLE, $remainingTargetQty)) / self::PERMILLE_PER_PERCENT
                : 100.0;

            if ($stock >= $remainingTargetQty) {
                $status = 'met';
                $metCount++;
            } elseif ($percent >= 50) {
                $status = 'partial';
            } else {
                $status = 'critical';
            }

            $deficit = max(0, $remainingTargetQty - $stock);
            $stockUnitPrice = $quotes->unitPriceOf($tid, $stock);
            $deficitUnitPrice = $quotes->unitPriceOf($tid, $deficit);
            $unitPrice = $deficit > 0 ? $deficitUnitPrice : ($stock > 0 ? $stockUnitPrice : null);
            $stockValue = $this->amountOf($stock, $stockUnitPrice);
            $deficitCost = $this->amountOf($deficit, $deficitUnitPrice);
            $stockSource = $this->priceSourceOf($quotes, $tid, $stock);
            $deficitSource = $this->priceSourceOf($quotes, $tid, $deficit);
            $stockSources[] = $stockSource;
            $deficitSources[] = $deficitSource;
            if ($stockValue === null || $deficitCost === null) {
                $missingPriceTypeIds[$tid] = $tid;
            }
            $totalInvested = $stockValue === null || $totalInvested === null ? null : $totalInvested + $stockValue;

            $item = [
                'id' => $target->getId()->toRfc4122(),
                'typeId' => $tid,
                'typeName' => $target->getTypeName(),
                'targetQuantity' => $target->getTargetQuantity(),
                'remainingTargetQuantity' => $remainingTargetQty,
                'stock' => $stock,
                'percent' => $percent,
                'status' => $status,
                'unitPrice' => $unitPrice,
                'stockValue' => $stockValue === null ? null : round($stockValue, 2),
                'deficit' => $deficit,
                'deficitCost' => $deficitCost === null ? null : round($deficitCost, 2),
                'stage' => $target->getStage(),
                'sourceProductTypeId' => $target->getSourceProductTypeId(),
                'inProduction' => $incoming->inProductionOf($tid),
                'onSale' => $incoming->onSaleOf($tid),
                'locations' => $stockData[$tid]['locations'] ?? [],
                'suggestedProjectRuns' => $percent < self::LOW_TARGET_PERCENT ? $this->runsCoveringDeficit($tid, $deficit) : null,
                'priceSources' => ['stock' => $stockSource, 'deficit' => $deficitSource],
            ];

            $stage = $target->getStage();
            $stageGroups[$stage][] = $item;
            $allItems[] = $item;

            if ($percent < 100 && ($worstItem === null || $percent < $worstItem['percent'])) {
                $worstItem = $item;
            }

            if ($stock < $remainingTargetQty) {
                $shoppingList[] = $item;
            }
        }

        // Sort shopping list by percent ASC (most critical first)
        usort($shoppingList, static fn (array $a, array $b) => $a['percent'] <=> $b['percent']);

        // Build stages output with health metrics (initialize all 4 stages)
        $stages = self::EMPTY_STAGES;
        foreach ($stageGroups as $stageName => $items) {
            $stageMet = 0;
            $stageTotalValue = 0.0;
            foreach ($items as $item) {
                if ($item['percent'] >= 100) {
                    $stageMet++;
                }
                $stageTotalValue = $item['stockValue'] === null || $stageTotalValue === null
                    ? null
                    : $stageTotalValue + $item['stockValue'];
            }

            $stages[$stageName] = [
                'items' => $items,
                'totalValue' => $stageTotalValue === null ? null : round($stageTotalValue, 2),
                'healthPercent' => round(($stageMet / count($items)) * 100, 1),
            ];
        }

        // KPI: pipeline health
        $totalTargets = count($targets);
        $pipelineHealth = round(($metCount / $totalTargets) * 100, 1);

        // KPI: bottleneck
        $bottleneck = null;
        if ($worstItem !== null) {
            $bottleneck = [
                'typeId' => $worstItem['typeId'],
                'typeName' => $worstItem['typeName'],
                'percent' => $worstItem['percent'],
                'blocksProducts' => $this->countBlockedProducts($targets, $worstItem['typeId']),
            ];
        }

        // KPI: estimated output
        $estOutput = $this->computeEstOutput($targets, $countedQuantities, $remainingTargetQuantities);

        $sortedMissingPriceTypeIds = array_values($missingPriceTypeIds);
        sort($sortedMissingPriceTypeIds);

        return [
            'targetCount' => $totalTargets,
            'assetsReadState' => $personalStock->assetsReadState,
            'stages' => $stages,
            'kpis' => [
                'pipelineHealth' => $pipelineHealth,
                'totalInvested' => $totalInvested === null ? null : round($totalInvested, 2),
                'bottleneck' => $bottleneck,
                'estOutput' => $estOutput,
            ],
            'shoppingList' => $shoppingList,
            'importsWithoutPlan' => $startingStockReduction['importsWithoutPlan'],
            'failedProducts' => $startingStockReduction['failedProducts'],
            'missingPriceTypeIds' => $sortedMissingPriceTypeIds,
            'priceSources' => [
                'stockValue' => $this->lowestCoverageSourceOf($stockSources),
                'deficitCost' => $this->lowestCoverageSourceOf($deficitSources),
            ],
        ];
    }

    private function runsCoveringDeficit(int $typeId, int $deficit): ?int
    {
        $producer = $this->activityProductRepository->findBlueprintForProduct($typeId, IndustryActivityType::Manufacturing->value)
            ?? $this->activityProductRepository->findBlueprintForProduct($typeId, IndustryActivityType::Reaction->value);

        return $producer === null ? null : intdiv($deficit + $producer->getQuantity() - 1, $producer->getQuantity());
    }

    private function amountOf(int $quantity, ?float $unitPrice): ?float
    {
        if ($quantity === 0) {
            return 0.0;
        }

        return $unitPrice === null ? null : $quantity * $unitPrice;
    }

    /**
     * @param array<int, array{typeName: string, quantity: int, stage: string}> $stockpileTargets
     * @return list<array{typeId: int, quantity: int}>
     */
    private function quoteRequestsOfTargets(array $stockpileTargets): array
    {
        $requests = [];
        foreach ($stockpileTargets as $typeId => $item) {
            if ($item['quantity'] > 0) {
                $requests[] = ['typeId' => $typeId, 'quantity' => $item['quantity']];
            }
        }

        return $requests;
    }

    /**
     * @param IndustryStockpileTarget[] $targets
     * @param array<int, int> $countedQuantities
     * @param array<int, int> $remainingTargetQuantities
     * @return list<array{typeId: int, quantity: int}>
     */
    private function statusQuoteRequests(array $targets, array $countedQuantities, array $remainingTargetQuantities): array
    {
        $requests = [];
        foreach ($targets as $target) {
            $typeId = $target->getTypeId();
            $stock = $countedQuantities[$typeId] ?? 0;
            $deficit = max(0, $remainingTargetQuantities[$typeId] - $stock);
            foreach ([$stock, $deficit] as $quantity) {
                if ($quantity > 0) {
                    $requests[] = ['typeId' => $typeId, 'quantity' => $quantity];
                }
            }
        }

        return $requests;
    }

    /**
     * @return array{market: string, side: string, method: string, coveragePercent: ?float}|null
     */
    private function priceSourceOf(WeightedSellQuotes $quotes, int $typeId, int $quantity): ?array
    {
        if ($quotes->unitPriceOf($typeId, $quantity) === null) {
            return null;
        }

        return PriceSource::jitaSellWeighted(PriceSource::partialPercentOf($quotes->coverageOf($typeId, $quantity)))->toArray();
    }

    /**
     * @param list<array{market: string, side: string, method: string, coveragePercent: ?float}|null> $sources
     * @return array{market: string, side: string, method: string, coveragePercent: ?float}|null
     */
    private function lowestCoverageSourceOf(array $sources): ?array
    {
        $valuedSources = array_filter($sources, static fn (?array $source): bool => $source !== null);
        if ($valuedSources === []) {
            return null;
        }

        $partialPercents = array_filter(
            array_column($valuedSources, 'coveragePercent'),
            static fn (?float $percent): bool => $percent !== null,
        );

        return PriceSource::jitaSellWeighted($partialPercents === [] ? null : min($partialPercents))->toArray();
    }

    /**
     * @param IndustryStockpileTarget[] $targets
     * @param array<int, int> $countedQuantities
     * @return array{remainingTargetQuantities: array<int, int>, importsWithoutPlan: list<int>, failedProducts: list<array{typeId: int, reason: string}>}
     */
    private function reduceTargetsByStartingStock(User $user, array $targets, array $countedQuantities): array
    {
        $stockpileImports = $this->importRepository->findByUserInCreationOrder($user);
        $importedProductTypeIds = array_map(static fn (IndustryStockpileImport $i): int => $i->getProductTypeId(), $stockpileImports);
        $targetSourceProductTypeIds = array_map(static fn (IndustryStockpileTarget $t): ?int => $t->getSourceProductTypeId(), $targets);
        $importsWithTargets = array_values(array_filter(
            $stockpileImports,
            static fn (IndustryStockpileImport $i): bool => in_array($i->getProductTypeId(), $targetSourceProductTypeIds, true),
        ));
        $reduction = $this->startingStockReducer->reduce($importsWithTargets, $countedQuantities, $user);

        $remainingTargetQuantities = [];
        $importsWithoutPlan = [];
        foreach ($targets as $target) {
            $source = $target->getSourceProductTypeId();
            $isImportRecorded = in_array($source, $importedProductTypeIds, true);
            $remainingTargetQuantities[$target->getTypeId()] = $isImportRecorded
                ? max(0, $target->getTargetQuantity() - ($reduction['reductionByTypeId'][$target->getTypeId()] ?? 0))
                : $target->getTargetQuantity();
            if ($source !== null && !$isImportRecorded) {
                $importsWithoutPlan[$source] = $source;
            }
        }
        ksort($importsWithoutPlan);

        return [
            'remainingTargetQuantities' => $remainingTargetQuantities,
            'importsWithoutPlan' => array_values($importsWithoutPlan),
            'failedProducts' => $reduction['failedProducts'],
        ];
    }

    /**
     * @return array<int, array{typeName: string, quantity: int, stage: string}>
     */
    private function finalProductTargetsOf(ItemsToStock $itemsToStock): array
    {
        $targets = [];
        foreach ($itemsToStock->items as $item) {
            $targets[$item['typeId']] = ['typeName' => $item['typeName'], 'quantity' => $item['quantity'], 'stage' => self::FINAL_PRODUCT_STAGE];
        }

        return $targets;
    }

    /**
     * @return array<int, array{typeName: string, quantity: int, stage: string}>
     */
    private function stockpileTargetsOf(User $user, int $typeId, int $runs, int $me): array
    {
        $producer = $this->producerOf($typeId);
        $plan = $this->planOfImport($user, $producer, $runs, $me);
        $needs = self::needsOf($plan);
        ksort($needs);
        $typeNames = $this->sdeTypeNames([$typeId, ...array_keys($needs)]);
        $typeIdsConsumedByTheProduct = array_merge(...array_map(
            static fn (Job $job): array => array_keys($job->materials),
            $plan->jobsFor($typeId),
        ));

        $targets = [$typeId => ['typeName' => $typeNames[$typeId], 'quantity' => $runs * $producer->getQuantity(), 'stage' => 'final_product']];
        foreach ($needs as $needTypeId => $quantity) {
            $targets[$needTypeId] = [
                'typeName' => $typeNames[$needTypeId],
                'quantity' => $quantity,
                'stage' => match (true) {
                    isset($plan->leaves[$needTypeId]) => 'raw_material',
                    \in_array($needTypeId, $typeIdsConsumedByTheProduct, true) => 'component',
                    default => 'intermediate',
                },
            ];
        }

        return $targets;
    }

    /**
     * @param list<int> $typeIds
     * @return array<int, string>
     */
    private function sdeTypeNames(array $typeIds): array
    {
        $typeNames = [];
        foreach ($this->entityManager->getRepository(InvType::class)->findBy(['typeId' => $typeIds]) as $type) {
            $typeNames[$type->getTypeId()] = $type->getTypeName();
        }

        $missingTypeIds = array_values(array_diff($typeIds, array_keys($typeNames)));
        if ($missingTypeIds !== []) {
            throw new TypeMissingFromSdeException($missingTypeIds);
        }

        return $typeNames;
    }

    /**
     * Count how many distinct final products are blocked by a given target typeId.
     *
     * @param IndustryStockpileTarget[] $targets
     */
    private function countBlockedProducts(array $targets, int $typeId): int
    {
        // Find which sourceProductTypeIds share this typeId's source
        $sourceIds = [];
        $mySource = null;
        foreach ($targets as $t) {
            if ($t->getTypeId() === $typeId) {
                $mySource = $t->getSourceProductTypeId();
            }
        }

        if ($mySource === null) {
            return 0;
        }

        $count = 0;
        foreach ($targets as $t) {
            if ($t->getStage() === 'final_product' && $t->getSourceProductTypeId() === $mySource) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param IndustryStockpileTarget[] $targets
     * @param array<int, int> $countedQuantities
     * @param array<int, int> $remainingTargetQuantities
     * @return array{ready: int, total: int, readyNames: list<string>}
     */
    private function computeEstOutput(array $targets, array $countedQuantities, array $remainingTargetQuantities): array
    {
        // Group targets by sourceProductTypeId
        $bySource = [];
        $finalProducts = [];

        foreach ($targets as $target) {
            $source = $target->getSourceProductTypeId();
            if ($source === null) {
                continue;
            }
            $bySource[$source][] = $target;
            if ($target->getStage() === 'final_product') {
                $finalProducts[] = [$target, $source];
            }
        }

        $total = count($finalProducts);
        $ready = 0;
        $readyNames = [];

        foreach ($finalProducts as [$finalProduct, $source]) {
            $upstreamMet = true;
            foreach ($bySource[$source] as $target) {
                if ($target !== $finalProduct && !$this->isRemainingTargetMet($target, $countedQuantities, $remainingTargetQuantities)) {
                    $upstreamMet = false;
                    break;
                }
            }

            if ($upstreamMet || $this->isRemainingTargetMet($finalProduct, $countedQuantities, $remainingTargetQuantities)) {
                $ready++;
                $readyNames[] = $finalProduct->getTypeName();
            }
        }

        return ['ready' => $ready, 'total' => $total, 'readyNames' => $readyNames];
    }

    /**
     * @param array<int, int> $countedQuantities
     * @param array<int, int> $remainingTargetQuantities
     */
    private function isRemainingTargetMet(IndustryStockpileTarget $target, array $countedQuantities, array $remainingTargetQuantities): bool
    {
        return ($countedQuantities[$target->getTypeId()] ?? 0) >= $remainingTargetQuantities[$target->getTypeId()];
    }
}
