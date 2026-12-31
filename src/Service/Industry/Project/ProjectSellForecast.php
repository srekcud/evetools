<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Industry\Domain\Cost;
use App\Industry\Domain\MissingData;
use App\Service\Industry\SellMarkets\SellMarketComparison;
use App\Service\Industry\SellMarkets\SellMarketComparisonResult;
use App\Service\Industry\SellMarkets\SellMarketRow;

final readonly class ProjectSellForecast
{
    public function __construct(
        private SellMarketComparison $comparison,
        private UnsoldProductsOfProject $unsoldProducts,
        private RemainingBomCost $remainingBomCost,
        private ProjectJobMaterialNeedsLoader $jobMaterialNeedsLoader,
        private ProjectSellTransport $sellTransport,
        private ProductPackagedVolumes $packagedVolumes,
    ) {
    }

    public function forecast(IndustryProject $project, \DateTimeImmutable $today, bool $onJitaOnly = false): SellForecast
    {
        $sellStructure = $onJitaOnly ? null : $this->sellStructureOf($project);
        $products = [];
        $route = null;
        foreach ($this->unsoldProducts->of($project, $project->getSales()) as $unsold) {
            $route ??= $this->sellTransport->routeOf($project, $sellStructure);
            $comparison = $this->comparison->compareAt($project->getOwner(), $sellStructure, $unsold->typeId, $unsold->unsoldQuantity, $today);
            $products[] = new ForecastedProduct(
                $unsold->typeId,
                $unsold->typeName,
                $unsold->unsoldQuantity,
                null === $sellStructure ? null : $this->rowOf($comparison, SellMarketComparison::CAPITAL_KEY),
                $this->rowOf($comparison, SellMarketComparison::JITA_KEY),
                null === $sellStructure ? null : $this->transportCostOf($unsold, $route->toSellStructure(...)),
                $this->transportCostOf($unsold, $route->toJita(...)),
            );
        }
        usort($products, static fn (ForecastedProduct $first, ForecastedProduct $second): int => $first->typeName <=> $second->typeName);

        $structureRevenues = null === $sellStructure ? [] : array_map(static fn (ForecastedProduct $product): ?float => $product->structureNetRevenue(), $products);
        $jitaRevenues = array_map(static fn (ForecastedProduct $product): ?float => $product->jitaNetRevenue(), $products);

        $structureNetRevenue = $this->totalOf($structureRevenues);
        $jitaNetRevenue = $this->totalOf($jitaRevenues);
        $structureTransports = null === $sellStructure ? [] : array_map(static fn (ForecastedProduct $product): ?float => $product->structureTransportCost, $products);
        $jitaTransports = array_map(static fn (ForecastedProduct $product): ?float => $product->jitaTransportCost, $products);
        $structureTransportCost = $this->totalOf($structureTransports);
        $jitaTransportCost = $this->totalOf($jitaTransports);
        $remainingCost = $this->remainingBomCost->of(
            $project,
            fn (): ?array => $this->jobMaterialNeedsLoader->load($project, $project->getBomItems()->toArray()),
        );

        return new SellForecast(
            $sellStructure,
            $products,
            $structureNetRevenue,
            $jitaNetRevenue,
            $this->unknownCountOf($structureRevenues),
            $this->unknownCountOf($jitaRevenues),
            $remainingCost->total,
            $remainingCost->unknownLineCount,
            $this->profitOf($structureNetRevenue, $structureTransportCost, $remainingCost->total),
            $this->profitOf($jitaNetRevenue, $jitaTransportCost, $remainingCost->total),
            $remainingCost->undeclaredConsumption,
            $remainingCost->undeclaredConsumptionValue(),
            $structureTransportCost,
            $jitaTransportCost,
            $this->unknownCountOf($structureTransports),
            $this->unknownCountOf($jitaTransports),
        );
    }

    private function profitOf(?float $netRevenue, ?float $transportCost, ?float $remainingCost): ?float
    {
        return null === $netRevenue || null === $transportCost || null === $remainingCost ? null : $netRevenue - $transportCost - $remainingCost;
    }

    /**
     * @param \Closure(float): Cost $costOf
     */
    private function transportCostOf(UnsoldProduct $product, \Closure $costOf): ?float
    {
        $packagedVolume = $this->packagedVolumes->volumeOf($product->typeId);
        $cost = null === $packagedVolume ? Cost::unknown(MissingData::itemVolume($product->typeId)) : $costOf($packagedVolume * $product->unsoldQuantity);

        return $cost->isKnown() ? $cost->amount()->amount : null;
    }

    private function sellStructureOf(IndustryProject $project): ?SellStructure
    {
        $id = $project->getSellStructureId();
        if (null === $id) {
            return null;
        }

        return new SellStructure($id, $project->getSellStructureName() ?? throw new \UnexpectedValueException(\sprintf('Sell structure %d of project %s has no name', $id, $project->getId()->toRfc4122())));
    }

    private function rowOf(SellMarketComparisonResult $comparison, string $key): SellMarketRow
    {
        foreach ($comparison->markets as $row) {
            if ($row->key === $key) {
                return $row;
            }
        }

        throw new \UnexpectedValueException(\sprintf('The comparison of type %d has no "%s" market', $comparison->typeId, $key));
    }

    /**
     * @param list<?float> $revenues
     */
    private function totalOf(array $revenues): ?float
    {
        if ($revenues === [] || \in_array(null, $revenues, true)) {
            return null;
        }

        return array_sum($revenues);
    }

    /**
     * @param list<?float> $revenues
     */
    private function unknownCountOf(array $revenues): int
    {
        return \count(array_filter($revenues, static fn (?float $revenue): bool => null === $revenue));
    }
}
