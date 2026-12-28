<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\MarketSide;
use App\Repository\Sde\InvTypeMaterialRepository;
use App\Repository\Sde\InvTypeRepository;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Service to calculate ore values: raw, compressed, and reprocessed.
 */
class OreValueService implements ResetInterface
{
    // Cache for compressed type mappings
    /** @var array<int, array{typeId: int, typeName: string}|null> */
    private array $compressedTypeCache = [];

    public function __construct(
        private readonly InvTypeRepository $invTypeRepository,
        private readonly InvTypeMaterialRepository $invTypeMaterialRepository,
        private readonly JitaMarketService $jitaMarketService,
        private readonly ?StructureMarketService $structureMarketService,
    ) {
    }

    /**
     * Get prices for multiple ore types in batch.
     *
     * @param int[] $typeIds
     * @param float $reprocessYield Reprocessing yield (0.0 to 1.0)
     * @param float $exportTax Export tax in ISK/m³ to subtract from Jita prices
     * @return array<int, array<string, mixed>> typeId => price data
     */
    public function getBatchOrePrices(array $typeIds, ?int $structureId = null, ?float $reprocessYield = null, float $exportTax = 0.0, MarketSide $side = MarketSide::Sell): array
    {
        if (empty($typeIds)) {
            return [];
        }

        $results = [];

        // Collect all type IDs we need (raw + compressed variants)
        $allTypeIds = $typeIds;
        $compressedMap = []; // rawTypeId => compressedTypeId

        foreach ($typeIds as $typeId) {
            $compressed = $this->findCompressedVariant($typeId);
            if ($compressed !== null) {
                $allTypeIds[] = $compressed['typeId'];
                $compressedMap[$typeId] = $compressed;
            }
        }

        // Get reprocess materials for all ore types
        $reprocessMaterials = $this->invTypeMaterialRepository->findByTypeIds($typeIds);

        // Collect all mineral type IDs needed for reprocess calculation
        $mineralTypeIds = [];
        foreach ($reprocessMaterials as $materials) {
            foreach ($materials as $material) {
                $mineralTypeIds[] = $material->getMaterialTypeId();
            }
        }
        $mineralTypeIds = array_unique($mineralTypeIds);

        // Add mineral type IDs to the price fetch
        $allTypeIds = array_unique(array_merge($allTypeIds, $mineralTypeIds));

        // Batch fetch Jita prices
        $jitaPrices = $side === MarketSide::Buy
            ? $this->jitaMarketService->getBuyPrices($allTypeIds)
            : $this->jitaMarketService->getPrices($allTypeIds);

        // Batch fetch structure prices if needed
        $structurePrices = [];
        if ($structureId !== null && $this->structureMarketService !== null) {
            $structurePrices = $side === MarketSide::Buy
                ? $this->structureMarketService->getHighestBuyPrices($structureId, $allTypeIds)
                : $this->structureMarketService->getLowestSellPrices($structureId, $allTypeIds);
        }

        // Build results
        foreach ($typeIds as $typeId) {
            // Get the raw ore type for volume
            $rawType = $this->invTypeRepository->find($typeId);
            $exportCostPerUnit = $this->exportCostPerUnit($exportTax, $rawType?->getVolume());

            // Raw Jita price with export tax applied
            $rawJitaPrice = $jitaPrices[$typeId] ?? null;
            $rawJitaPriceNet = null;
            if ($rawJitaPrice !== null && $exportCostPerUnit !== null) {
                $rawJitaPriceNet = max(0, $rawJitaPrice - $exportCostPerUnit);
            }

            $result = [
                'rawUnitPrice' => $rawJitaPriceNet,
                'compressedTypeId' => null,
                'compressedTypeName' => null,
                'compressedUnitPrice' => null,
                'compressedEquivalentPrice' => null,
                'structureUnitPrice' => $structurePrices[$typeId] ?? null,
                'structureCompressedUnitPrice' => null,
                'structureCompressedEquivalentPrice' => null,
                'reprocessValue' => null,
                'structureReprocessValue' => null,
                'reprocessYield' => $reprocessYield,
            ];

            // Compressed prices
            if (isset($compressedMap[$typeId])) {
                $compressed = $compressedMap[$typeId];
                $result['compressedTypeId'] = $compressed['typeId'];
                $result['compressedTypeName'] = $compressed['typeName'];

                $compressedJitaPrice = $jitaPrices[$compressed['typeId']] ?? null;

                // Get compressed ore volume for export tax calculation
                $compressedType = $this->invTypeRepository->find($compressed['typeId']);
                $compressedExportCost = $this->exportCostPerUnit($exportTax, $compressedType?->getVolume());

                $rawPortionSize = $rawType?->getPortionSize();
                $compressedPortionSize = $compressedType?->getPortionSize();

                if ($compressedJitaPrice !== null && $compressedExportCost !== null) {
                    $compressedJitaPriceNet = max(0.0, $compressedJitaPrice - $compressedExportCost);
                    $result['compressedUnitPrice'] = $compressedJitaPriceNet;
                    $result['compressedEquivalentPrice'] = $this->compressedEquivalentPrice($compressedJitaPriceNet, $rawPortionSize, $compressedPortionSize);
                }

                $structureCompressedUnitPrice = $structurePrices[$compressed['typeId']] ?? null;
                $result['structureCompressedUnitPrice'] = $structureCompressedUnitPrice;
                if ($structureCompressedUnitPrice !== null) {
                    $result['structureCompressedEquivalentPrice'] = $this->compressedEquivalentPrice($structureCompressedUnitPrice, $rawPortionSize, $compressedPortionSize);
                }
            }

            // Reprocess value calculation
            if ($reprocessYield !== null && isset($reprocessMaterials[$typeId])) {
                $portionSize = $rawType?->getPortionSize() ?? 100;

                // Jita reprocess value
                $jitaReprocessValue = 0.0;
                $hasAllJitaPrices = true;

                foreach ($reprocessMaterials[$typeId] as $material) {
                    $mineralPrice = $jitaPrices[$material->getMaterialTypeId()] ?? null;
                    if ($mineralPrice === null) {
                        $hasAllJitaPrices = false;
                        break;
                    }
                    $jitaReprocessValue += ($material->getQuantity() * $reprocessYield) * $mineralPrice;
                }

                if ($hasAllJitaPrices && $jitaReprocessValue > 0) {
                    $result['reprocessValue'] = $jitaReprocessValue / $portionSize;
                }

                // Structure reprocess value (if structure prices available)
                if (!empty($structurePrices)) {
                    $structureReprocessValue = 0.0;
                    $hasAllStructurePrices = true;

                    foreach ($reprocessMaterials[$typeId] as $material) {
                        $mineralPrice = $structurePrices[$material->getMaterialTypeId()] ?? null;
                        if ($mineralPrice === null) {
                            $hasAllStructurePrices = false;
                            break;
                        }
                        $structureReprocessValue += ($material->getQuantity() * $reprocessYield) * $mineralPrice;
                    }

                    if ($hasAllStructurePrices && $structureReprocessValue > 0) {
                        $result['structureReprocessValue'] = $structureReprocessValue / $portionSize;
                    }
                }
            }

            $results[$typeId] = $result;
        }

        return $results;
    }

    private function exportCostPerUnit(float $exportTax, ?float $volume): ?float
    {
        if ($exportTax <= 0.0) {
            return 0.0;
        }

        return $volume === null ? null : $exportTax * $volume;
    }

    private function compressedEquivalentPrice(float $compressedUnitPrice, ?int $rawPortionSize, ?int $compressedPortionSize): ?float
    {
        if ($rawPortionSize === null || $rawPortionSize <= 0 || $compressedPortionSize === null || $compressedPortionSize <= 0) {
            return null;
        }

        return $compressedUnitPrice * $compressedPortionSize / $rawPortionSize;
    }

    /**
     * Find the compressed variant of an ore type.
     *
     * @return array{typeId: int, typeName: string}|null
     */
    private function findCompressedVariant(int $rawTypeId): ?array
    {
        if (isset($this->compressedTypeCache[$rawTypeId])) {
            return $this->compressedTypeCache[$rawTypeId];
        }

        // Get the raw ore type
        $rawType = $this->invTypeRepository->find($rawTypeId);
        if ($rawType === null) {
            $this->compressedTypeCache[$rawTypeId] = null;
            return null;
        }

        $rawName = $rawType->getTypeName();

        // If already compressed, return null
        if (str_contains($rawName, 'Compressed')) {
            $this->compressedTypeCache[$rawTypeId] = null;
            return null;
        }

        // Search for "Compressed {OreNam}" variant
        $compressedName = 'Compressed ' . $rawName;
        $compressedType = $this->invTypeRepository->findOneBy(['typeName' => $compressedName]);

        if ($compressedType === null) {
            $this->compressedTypeCache[$rawTypeId] = null;
            return null;
        }

        $result = [
            'typeId' => $compressedType->getTypeId(),
            'typeName' => $compressedType->getTypeName(),
        ];

        $this->compressedTypeCache[$rawTypeId] = $result;
        return $result;
    }

    public function reset(): void
    {
        $this->compressedTypeCache = [];
    }
}
