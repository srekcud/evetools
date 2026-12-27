<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Enum\IndustryActivityType;
use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Decryptor;
use App\Industry\Domain\InventionOutcome;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Memory\ReadScopeMemory;

final readonly class BlueprintLineDemand
{
    private const string JOB_GROUP = 'blueprint';
    private const string PRODUCT_BLUEPRINTS = 'product-blueprints';

    public function __construct(
        private InventionCatalog $inventionCatalog,
        private Decryptors $decryptors,
        private IndustryActivityProductRepository $activityProductRepository,
        private ReadScopeMemory $memory = new ReadScopeMemory(),
    ) {
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     * @param array<string, int|null> $locationIdByStructureId
     * @param array<int, int> $decryptorTypeIdByProductTypeId
     * @param array<int, int> $inventionSourceTypeIdByProductTypeId
     * @param array<int, int> $declaredRunsByProductTypeId
     */
    public function of(array $bomLines, array $locationIdByStructureId, array $decryptorTypeIdByProductTypeId, array $inventionSourceTypeIdByProductTypeId, array $declaredRunsByProductTypeId): BlueprintStationNeeds
    {
        $demand = new BlueprintStationNeeds();
        $inventionLinesByProduct = $this->linesByProduct($bomLines, IndustryProjectBomLine::ACTIVITY_INVENTION);
        $copyLinesByProduct = $this->linesByProduct($bomLines, IndustryProjectBomLine::ACTIVITY_COPY);
        $manufacturingLinesByProduct = $this->manufacturingLinesByProduct($bomLines);

        $inventions = [];
        foreach ($inventionLinesByProduct as $productTypeId => $lines) {
            $invention = $this->inventionOf($productTypeId, $decryptorTypeIdByProductTypeId, $inventionSourceTypeIdByProductTypeId);
            if (null === $invention) {
                $this->markUnknownWhenStarted($demand, $lines);

                continue;
            }

            $inventions[$productTypeId] = $invention;
        }

        $mainInventionLineBySourceProduct = $this->mainInventionLineBySourceProduct($inventions, $inventionLinesByProduct);
        $copyCountByProduct = array_map('count', $copyLinesByProduct);

        foreach ($inventions as $productTypeId => ['recipe' => $recipe, 'decryptor' => $decryptor]) {
            foreach ($inventionLinesByProduct[$productTypeId] as $line) {
                $needs = $this->inventionNeedsOf($line, $recipe, $decryptor);
                $sourceProductTypeId = $recipe->t1ProductTypeId;
                if (null !== $sourceProductTypeId && \array_key_exists($sourceProductTypeId, $copyCountByProduct) && ($mainInventionLineBySourceProduct[$sourceProductTypeId] ?? null) === $line) {
                    $needs[$recipe->t1BlueprintTypeId] = $copyCountByProduct[$sourceProductTypeId];
                }

                $this->addLineNeeds($demand, $line, $needs, $locationIdByStructureId);
            }

            $this->addInventedCopies($demand, $productTypeId, $recipe, $decryptor, $inventionLinesByProduct[$productTypeId], $manufacturingLinesByProduct[$productTypeId] ?? [], $declaredRunsByProductTypeId, $locationIdByStructureId);
        }

        foreach ($copyLinesByProduct as $productTypeId => $lines) {
            $this->addCopies($demand, $productTypeId, $lines, $manufacturingLinesByProduct[$productTypeId] ?? [], \array_key_exists($productTypeId, $mainInventionLineBySourceProduct), $locationIdByStructureId);
        }

        return $demand;
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     *
     * @return array<int, list<IndustryProjectBomLine>>
     */
    private function linesByProduct(array $bomLines, string $activityType): array
    {
        $linesByProduct = [];
        foreach ($bomLines as $line) {
            if ($line->isJob() && self::JOB_GROUP === $line->getJobGroup() && $activityType === $line->getActivityType() && $this->runsOf($line) > 0) {
                $linesByProduct[$line->getTypeId()][] = $line;
            }
        }

        return $linesByProduct;
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     *
     * @return array<int, list<IndustryProjectBomLine>>
     */
    private function manufacturingLinesByProduct(array $bomLines): array
    {
        $linesByProduct = [];
        foreach ($bomLines as $line) {
            if ($line->isJob() && IndustryProjectBomLine::ACTIVITY_MANUFACTURING === $line->getActivityType() && $this->runsOf($line) > 0) {
                $linesByProduct[$line->getTypeId()][] = $line;
            }
        }

        return $linesByProduct;
    }

    /**
     * @param array<int, int> $decryptorTypeIdByProductTypeId
     * @param array<int, int> $inventionSourceTypeIdByProductTypeId
     *
     * @return array{recipe: InventionRecipe, decryptor: ?Decryptor}|null
     */
    private function inventionOf(int $productTypeId, array $decryptorTypeIdByProductTypeId, array $inventionSourceTypeIdByProductTypeId): ?array
    {
        $recipe = $this->inventionCatalog->inventionOf($productTypeId, $inventionSourceTypeIdByProductTypeId[$productTypeId] ?? null);
        if (null === $recipe) {
            return null;
        }

        if (!\array_key_exists($productTypeId, $decryptorTypeIdByProductTypeId)) {
            return ['recipe' => $recipe, 'decryptor' => null];
        }

        $decryptor = $this->decryptors->ofType($decryptorTypeIdByProductTypeId[$productTypeId]);

        return null === $decryptor ? null : ['recipe' => $recipe, 'decryptor' => $decryptor];
    }

    /**
     * @param array<int, array{recipe: InventionRecipe, decryptor: ?Decryptor}> $inventions
     * @param array<int, list<IndustryProjectBomLine>> $inventionLinesByProduct
     *
     * @return array<int, IndustryProjectBomLine>
     */
    private function mainInventionLineBySourceProduct(array $inventions, array $inventionLinesByProduct): array
    {
        $candidatesBySourceProduct = [];
        foreach ($inventions as $productTypeId => ['recipe' => $recipe]) {
            if (null !== $recipe->t1ProductTypeId) {
                $candidatesBySourceProduct[$recipe->t1ProductTypeId] = [...($candidatesBySourceProduct[$recipe->t1ProductTypeId] ?? []), ...$inventionLinesByProduct[$productTypeId]];
            }
        }

        return array_map($this->largestLineOf(...), $candidatesBySourceProduct);
    }

    /**
     * @return array<int, int>
     */
    private function inventionNeedsOf(IndustryProjectBomLine $line, InventionRecipe $recipe, ?Decryptor $decryptor): array
    {
        $attempts = $this->runsOf($line);
        $needs = [];
        foreach ($recipe->datacores as $datacore) {
            $needs[$datacore->typeId] = ($needs[$datacore->typeId] ?? 0) + $datacore->baseQuantityPerRun->value * $attempts;
        }

        if (null !== $decryptor) {
            $needs[$decryptor->typeId] = ($needs[$decryptor->typeId] ?? 0) + $attempts;
        }

        return $needs;
    }

    /**
     * @param list<IndustryProjectBomLine> $inventionLines
     * @param list<IndustryProjectBomLine> $manufacturingLines
     * @param array<int, int> $declaredRunsByProductTypeId
     * @param array<string, int|null> $locationIdByStructureId
     */
    private function addInventedCopies(BlueprintStationNeeds $demand, int $productTypeId, InventionRecipe $recipe, ?Decryptor $decryptor, array $inventionLines, array $manufacturingLines, array $declaredRunsByProductTypeId, array $locationIdByStructureId): void
    {
        if ([] === $manufacturingLines) {
            return;
        }

        $manufacturingRuns = array_sum(array_map($this->runsOf(...), $manufacturingLines));
        $declaredRuns = \array_key_exists($productTypeId, $declaredRunsByProductTypeId) ? $declaredRunsByProductTypeId[$productTypeId] : 0;
        $runsToInvent = $manufacturingRuns - min($declaredRuns, $manufacturingRuns);
        if (0 === $runsToInvent) {
            return;
        }

        $blueprintTypeId = $this->blueprintTypeIdOf($productTypeId);
        if (null === $blueprintTypeId) {
            $this->markUnknownWhenStarted($demand, $inventionLines);

            return;
        }

        $runsPerInventedCopy = InventionOutcome::of($recipe->baseRuns, $decryptor)->runs->value;
        $this->addLineNeeds($demand, $this->largestLineOf($manufacturingLines), [$blueprintTypeId => (int) ceil($runsToInvent / $runsPerInventedCopy)], $locationIdByStructureId);
    }

    /**
     * @param list<IndustryProjectBomLine> $copyLines
     * @param list<IndustryProjectBomLine> $manufacturingLines
     * @param array<string, int|null> $locationIdByStructureId
     */
    private function addCopies(BlueprintStationNeeds $demand, int $productTypeId, array $copyLines, array $manufacturingLines, bool $feedsInvention, array $locationIdByStructureId): void
    {
        $blueprintTypeId = $this->blueprintTypeIdOf($productTypeId);
        if (null === $blueprintTypeId) {
            $this->markUnknownWhenStarted($demand, $copyLines);

            return;
        }

        $copyStationKeys = [];
        foreach ($copyLines as $line) {
            $copyStationKeys[StationKey::of($line, $locationIdByStructureId)] = true;
        }

        foreach (array_keys($copyStationKeys) as $stationKey) {
            $demand->add($blueprintTypeId, $stationKey, 1, 0);
        }

        if (!$feedsInvention && [] !== $manufacturingLines) {
            $this->addLineNeeds($demand, $this->largestLineOf($manufacturingLines), [$blueprintTypeId => \count($copyLines)], $locationIdByStructureId);
        }
    }

    /**
     * @param array<int, int> $needs
     * @param array<string, int|null> $locationIdByStructureId
     */
    private function addLineNeeds(BlueprintStationNeeds $demand, IndustryProjectBomLine $line, array $needs, array $locationIdByStructureId): void
    {
        $consumption = StartedJobConsumption::ofLine($line, $needs) ?? throw new \LogicException(\sprintf('The consumption of line %s is unknown although its needs are known.', $line->getId()->toRfc4122()));
        $stationKey = StationKey::of($line, $locationIdByStructureId);
        foreach ($needs as $typeId => $neededQuantity) {
            $demand->add($typeId, $stationKey, $neededQuantity, $consumption[$typeId] ?? 0);
        }
    }

    /**
     * @param list<IndustryProjectBomLine> $lines
     */
    private function markUnknownWhenStarted(BlueprintStationNeeds $demand, array $lines): void
    {
        foreach ($lines as $line) {
            if (null === StartedJobConsumption::ofLine($line, null)) {
                $demand->markConsumptionUnknown();
            }
        }
    }

    private function blueprintTypeIdOf(int $productTypeId): ?int
    {
        return $this->memory->remember(
            self::PRODUCT_BLUEPRINTS,
            $productTypeId,
            fn (): ?int => $this->activityProductRepository->findBlueprintForProduct($productTypeId, IndustryActivityType::Manufacturing->value)?->getTypeId(),
        );
    }

    /**
     * @param list<IndustryProjectBomLine> $lines
     */
    private function largestLineOf(array $lines): IndustryProjectBomLine
    {
        usort($lines, fn (IndustryProjectBomLine $left, IndustryProjectBomLine $right): int => [$this->runsOf($right), $left->getId()->toRfc4122()] <=> [$this->runsOf($left), $right->getId()->toRfc4122()]);

        return $lines[0];
    }

    private function runsOf(IndustryProjectBomLine $line): int
    {
        return $line->getRuns() ?? throw new \UnexpectedValueException(\sprintf('Job line %s has no runs.', $line->getId()->toRfc4122()));
    }
}
