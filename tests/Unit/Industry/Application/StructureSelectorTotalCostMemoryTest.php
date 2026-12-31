<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StructureChoiceStatus;
use App\Industry\Application\StructureJobBasis;
use App\Industry\Application\StructureSelectionPolicy;
use App\Industry\Application\StructureSelector;
use App\Industry\Application\StructureTotalCostComparator;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Isk;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Tests\Unit\Industry\Application\Double\InMemoryAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryMarketPrices;
use App\Tests\Unit\Industry\Application\Double\RecordingAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\RecordingMarketPrices;
use App\Tests\Unit\Industry\Application\Double\StructureTotalCostExample as Example;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StructureSelector::class)]
#[Group('issue-2135')]
final class StructureSelectorTotalCostMemoryTest extends TestCase
{
    private const float MINIMUM_SAVING = 100_000.0;
    private const int OTHER_PRODUCT_TYPE_ID = 12011;

    private RecordingMarketPrices $marketPrices;
    private RecordingAdjustedPrices $adjustedPrices;

    public function testOneSelectionValuesTheMaterialsOncePerDistinctMultiplierAndTheEstimatedItemValueOnce(): void
    {
        $selector = $this->selectorOver([Example::workshopStructureWithNeutralRig(), Example::structureC(), Example::structureD()]);

        $choice = $selector->select(ActivityKind::Manufacturing, Example::PRODUCT_CATEGORY, null, $this->basisOf(Example::recipe()));

        self::assertSame('C', $choice->structure?->id);
        self::assertSame(StructureChoiceStatus::BestByTotalCost, $choice->status);
        self::assertCount(2, $this->marketPrices->requests);
        self::assertCount(1, $this->adjustedPrices->requests);
    }

    public function testSelectingTheSameJobAgainReusesTheChoiceWithoutValuingAnything(): void
    {
        $selector = $this->selectorOver([Example::workshopStructureWithNeutralRig(), Example::structureC(), Example::structureD()]);
        $basis = $this->basisOf(Example::recipe());

        $first = $selector->select(ActivityKind::Manufacturing, Example::PRODUCT_CATEGORY, null, $basis);
        $marketRequestsAfterFirst = \count($this->marketPrices->requests);
        $adjustedRequestsAfterFirst = \count($this->adjustedPrices->requests);
        $second = $selector->select(ActivityKind::Manufacturing, Example::PRODUCT_CATEGORY, null, $this->basisOf(Example::recipe()));

        self::assertSame($first, $second);
        self::assertCount($marketRequestsAfterFirst, $this->marketPrices->requests);
        self::assertCount($adjustedRequestsAfterFirst, $this->adjustedPrices->requests);
    }

    public function testAnotherProductOrOtherReferenceRunsAreSelectedSeparately(): void
    {
        $selector = $this->selectorOver([Example::workshopStructureWithNeutralRig(), Example::structureC()]);

        $selector->select(ActivityKind::Manufacturing, Example::PRODUCT_CATEGORY, null, $this->basisOf(Example::recipe()));
        $afterFirst = \count($this->marketPrices->requests);
        $selector->select(ActivityKind::Manufacturing, Example::PRODUCT_CATEGORY, null, $this->basisOf($this->otherRecipe()));
        $afterOtherProduct = \count($this->marketPrices->requests);
        $selector->select(ActivityKind::Manufacturing, Example::PRODUCT_CATEGORY, null, $this->basisOf(Example::recipe(), 1));

        self::assertGreaterThan($afterFirst, $afterOtherProduct);
        self::assertGreaterThan($afterOtherProduct, \count($this->marketPrices->requests));
    }

    public function testTheSmallReferenceRunsStillKeepTheFavoriteStructureWhenTheSavingIsBelowTheMinimum(): void
    {
        $selector = $this->selectorOver([Example::workshopStructureWithNeutralRig(), Example::structureC(), Example::structureD()]);

        $large = $selector->select(ActivityKind::Manufacturing, Example::PRODUCT_CATEGORY, null, $this->basisOf(Example::recipe()));
        $small = $selector->select(ActivityKind::Manufacturing, Example::PRODUCT_CATEGORY, null, $this->basisOf(Example::recipe(), 1));

        self::assertSame('C', $large->structure?->id);
        self::assertSame('A', $small->structure?->id);
        self::assertSame(StructureChoiceStatus::BestInFavoriteSystem, $small->status);
    }

    /**
     * @param list<ProductionStructure> $structures
     */
    private function selectorOver(array $structures): StructureSelector
    {
        $this->marketPrices = new RecordingMarketPrices(new InMemoryMarketPrices([
            Example::MATERIAL_TYPE_ID => Example::MATERIAL_UNIT_PRICE,
            self::OTHER_PRODUCT_TYPE_ID => 250.0,
        ]));
        $this->adjustedPrices = new RecordingAdjustedPrices(new InMemoryAdjustedPrices([
            Example::MATERIAL_TYPE_ID => Example::MATERIAL_UNIT_PRICE,
            self::OTHER_PRODUCT_TYPE_ID => 250.0,
        ]));

        return new StructureSelector(
            $structures,
            new FavoriteSystems(Example::WORKSHOP_SYSTEM_ID, null),
            Example::costIndices(),
            new StructureTotalCostComparator(
                $this->marketPrices,
                $this->adjustedPrices,
                Example::costIndices(),
                Example::jumpDistances(),
                Example::itemVolumes(),
            ),
            new StructureSelectionPolicy(true, new Isk(self::MINIMUM_SAVING)),
        );
    }

    private function basisOf(Recipe $recipe, int $referenceRuns = Example::REFERENCE_RUNS): StructureJobBasis
    {
        return new StructureJobBasis($recipe, new Runs($referenceRuns));
    }

    private function otherRecipe(): Recipe
    {
        return new Recipe(
            self::OTHER_PRODUCT_TYPE_ID,
            ActivityKind::Manufacturing,
            new OutputPerRun(1),
            [new RecipeMaterial(self::OTHER_PRODUCT_TYPE_ID, new Quantity(10000))],
            new Runs(300),
            3600,
        );
    }
}
