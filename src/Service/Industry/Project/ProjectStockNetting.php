<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Industry\Domain\Plan;

class ProjectStockNetting
{
    public function __construct(
        private readonly IndustryProjectService $projectService,
        private readonly ProjectJobMaterialNeedsLoader $needsLoader,
    ) {
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     * @param array<int, int>              $containerQuantitiesByTypeId
     * @param array<int, int>              $consumedQuantitiesByTypeId
     */
    public function of(IndustryProject $project, array $bomLines, array $containerQuantitiesByTypeId, array $consumedQuantitiesByTypeId): StockNettedLines
    {
        $componentLinesByTypeId = [];
        foreach ($bomLines as $line) {
            if ($line->isComponentJob() && self::holdsStock($line->getTypeId(), $containerQuantitiesByTypeId, $consumedQuantitiesByTypeId)) {
                $componentLinesByTypeId[$line->getTypeId()][] = $line;
            }
        }
        if ([] === $componentLinesByTypeId) {
            return StockNettedLines::none();
        }

        $grossProduction = $this->needsLoader->planOf($project);
        if (null === $grossProduction) {
            return StockNettedLines::none();
        }

        $externalStockByTypeId = self::externalStockExceedingTheGrossPlan($componentLinesByTypeId, $grossProduction->plan, $containerQuantitiesByTypeId, $consumedQuantitiesByTypeId);
        if ([] === $externalStockByTypeId) {
            return StockNettedLines::none();
        }

        try {
            $nettedProduction = $this->projectService->planWithIntermediateStockOf($project, $project->getOwner(), $externalStockByTypeId);
        } catch (\RuntimeException) {
            return StockNettedLines::none();
        }

        return StockNettedLines::of($bomLines, $grossProduction->plan, $nettedProduction->plan)->withNettedProduction($nettedProduction);
    }

    /**
     * @param array<int, int> $containerQuantitiesByTypeId
     * @param array<int, int> $consumedQuantitiesByTypeId
     */
    private static function holdsStock(int $typeId, array $containerQuantitiesByTypeId, array $consumedQuantitiesByTypeId): bool
    {
        return QuantitiesByTypeId::quantityOf($containerQuantitiesByTypeId, $typeId) > 0
            || QuantitiesByTypeId::quantityOf($consumedQuantitiesByTypeId, $typeId) > 0;
    }

    /**
     * @param array<int, list<IndustryProjectBomLine>> $componentLinesByTypeId
     * @param array<int, int>                          $containerQuantitiesByTypeId
     * @param array<int, int>                          $consumedQuantitiesByTypeId
     *
     * @return array<int, int>
     */
    private static function externalStockExceedingTheGrossPlan(array $componentLinesByTypeId, Plan $grossPlan, array $containerQuantitiesByTypeId, array $consumedQuantitiesByTypeId): array
    {
        $externalStockByTypeId = [];
        foreach ($componentLinesByTypeId as $typeId => $lines) {
            $grossIntermediate = $grossPlan->intermediates[$typeId] ?? null;
            if (null === $grossIntermediate || 0 === $grossIntermediate->totalRuns()) {
                continue;
            }

            $deliveredRuns = array_sum(array_map(static fn (IndustryProjectBomLine $line): int => $line->getDeliveredRuns(), $lines));
            $deliveredQuantity = $deliveredRuns * $grossIntermediate->unitsPerRun();
            $externalStock = max(0, QuantitiesByTypeId::quantityOf($containerQuantitiesByTypeId, $typeId) + QuantitiesByTypeId::quantityOf($consumedQuantitiesByTypeId, $typeId) - $deliveredQuantity);
            if ($externalStock > $grossIntermediate->consumedStock->value) {
                $externalStockByTypeId[$typeId] = $externalStock;
            }
        }

        return $externalStockByTypeId;
    }
}
