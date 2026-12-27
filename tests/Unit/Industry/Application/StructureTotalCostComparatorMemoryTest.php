<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StructureCostBreakdown;
use App\Industry\Application\StructureCostMemory;
use App\Industry\Application\StructureRig;
use App\Industry\Application\StructureTotalCostComparator;
use App\Industry\Application\StructureType;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\MissingData;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\RigBonus;
use App\Industry\Domain\RigSecurityModifiers;
use App\Industry\Domain\Runs;
use App\Industry\Domain\SecurityClass;
use App\Tests\Unit\Industry\Application\Double\InMemoryAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryItemVolumes;
use App\Tests\Unit\Industry\Application\Double\InMemoryMarketPrices;
use App\Tests\Unit\Industry\Application\Double\RecordingAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\RecordingItemVolumes;
use App\Tests\Unit\Industry\Application\Double\RecordingMarketPrices;
use App\Tests\Unit\Industry\Application\Double\StructureTotalCostExample as Example;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StructureTotalCostComparator::class)]
#[CoversClass(StructureCostMemory::class)]
#[Group('issue-1569')]
final class StructureTotalCostComparatorMemoryTest extends TestCase
{
    private const int OTHER_PRODUCT_TYPE_ID = 12011;
    private const int OTHER_MATERIAL_TYPE_ID = 11531;
    private const float OTHER_MATERIAL_UNIT_PRICE = 250.0;

    private RecordingMarketPrices $marketPrices;
    private RecordingAdjustedPrices $adjustedPrices;
    private RecordingItemVolumes $itemVolumes;

    public function testSharingTheMemoryGivesTheSameBreakdownsAndValuesEachRecipeRunsAndMultiplierOnce(): void
    {
        $cases = [
            [Example::recipe(), 10, Example::structureC()],
            [Example::recipe(), 10, Example::structureD()],
            [Example::recipe(), 10, Example::workshopStructureWithoutRig()],
            [Example::recipe(), 7, Example::structureC()],
            [$this->otherRecipe(), 10, Example::structureC()],
        ];
        $expected = [];
        $reference = $this->comparator();
        foreach ($cases as [$recipe, $runs, $structure]) {
            $expected[] = $this->breakdownOf($reference, $recipe, $runs, $structure);
        }

        $comparator = $this->comparator();
        $memory = new StructureCostMemory();
        $shared = [];
        foreach ($cases as [$recipe, $runs, $structure]) {
            $shared[] = $this->breakdownOf($comparator, $recipe, $runs, $structure, $memory);
        }

        self::assertEquals($expected, $shared);
        self::assertCount(4, $this->marketPrices->requests);
        self::assertCount(3, $this->adjustedPrices->requests);
    }

    public function testStructureWithoutSolarSystemRemembersTheMaterialsAndKeepsInstallationAndTransportUnknown(): void
    {
        $comparator = $this->comparator();
        $memory = new StructureCostMemory();

        $first = $this->breakdownOf($comparator, Example::recipe(), 10, Example::riggedStructure('Y', null), $memory);
        $second = $this->breakdownOf($comparator, Example::recipe(), 10, Example::riggedStructure('Z', null), $memory);

        self::assertSame([9_000_000.0, 9_000_000.0], [$first->materials->amount()->amount, $second->materials->amount()->amount]);
        self::assertEquals([MissingData::costIndex()], $second->installation->missingData);
        self::assertEquals([MissingData::jumpRoute()], $second->transport->missingData);
        self::assertCount(1, $this->marketPrices->requests);
    }

    public function testMissingMarketPriceStaysUnknownForEveryStructureSharingTheMemory(): void
    {
        $comparator = $this->comparator([]);
        $memory = new StructureCostMemory();

        $first = $this->breakdownOf($comparator, Example::recipe(), 10, Example::structureC(), $memory);
        $second = $this->breakdownOf($comparator, Example::recipe(), 10, Example::structureD(), $memory);

        self::assertFalse($first->materials->isKnown());
        self::assertFalse($second->materials->isKnown());
        self::assertEquals([MissingData::marketPrice(Example::MATERIAL_TYPE_ID)], $second->materials->missingData);
        self::assertCount(1, $this->marketPrices->requests);
    }

    public function testMultipliersDifferingAtTheThirdDecimalAreValuedSeparately(): void
    {
        $comparator = $this->comparator();
        $memory = new StructureCostMemory();

        $first = $this->breakdownOf($comparator, Example::recipe(), 10, $this->structureWithRigReduction('J', 10.0), $memory);
        $second = $this->breakdownOf($comparator, Example::recipe(), 10, $this->structureWithRigReduction('K', 10.1), $memory);

        self::assertSame([9_000_000.0, 8_990_000.0], [$first->materials->amount()->amount, $second->materials->amount()->amount]);
        self::assertCount(2, $this->marketPrices->requests);
    }

    public function testTransportedVolumeIsReadOncePerRecipeAndRunsWhateverTheStructure(): void
    {
        $cases = [
            [Example::recipe(), 10, Example::structureC()],
            [Example::recipe(), 10, Example::structureD()],
            [Example::recipe(), 7, Example::structureC()],
            [$this->otherRecipe(), 10, Example::structureD()],
        ];
        $expected = [];
        $reference = $this->comparator();
        foreach ($cases as [$recipe, $runs, $structure]) {
            $expected[] = $this->breakdownOf($reference, $recipe, $runs, $structure);
        }

        $comparator = $this->comparator();
        $memory = new StructureCostMemory();
        $shared = [];
        foreach ($cases as [$recipe, $runs, $structure]) {
            $shared[] = $this->breakdownOf($comparator, $recipe, $runs, $structure, $memory);
        }

        self::assertEquals($expected, $shared);
        self::assertSame([2000.0, 2000.0, 1400.0], [$shared[0]->transportedCubicMeters, $shared[1]->transportedCubicMeters, $shared[2]->transportedCubicMeters]);
        self::assertCount(6, $this->itemVolumes->requests);
    }

    public function testMissingVolumeStaysUnknownForEveryStructureSharingTheMemory(): void
    {
        $comparator = $this->comparator();
        $memory = new StructureCostMemory();
        $recipe = new Recipe(Example::PRODUCT_TYPE_ID, ActivityKind::Manufacturing, new OutputPerRun(1), [new RecipeMaterial(999999, new Quantity(1))], new Runs(300), 3600);

        $first = $this->breakdownOf($comparator, $recipe, 10, Example::structureC(), $memory);
        $second = $this->breakdownOf($comparator, $recipe, 10, Example::structureD(), $memory);

        self::assertEquals([MissingData::itemVolume(999999)], $first->transport->missingData);
        self::assertEquals([MissingData::itemVolume(999999)], $second->transport->missingData);
        self::assertNull($second->transportedCubicMeters);
        self::assertSame(8, $second->jumps);
    }

    private function structureWithRigReduction(string $id, float $reductionPercent): ProductionStructure
    {
        return new ProductionStructure(
            $id,
            StructureType::EngineeringComplex,
            SecurityClass::HighSec,
            Example::WORKSHOP_SYSTEM_ID,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            Multiplier::one(),
            [new StructureRig(new RigBonus($reductionPercent, new RigSecurityModifiers(1.0, 1.9, 2.1)), [Example::PRODUCT_CATEGORY])],
            Multiplier::one(),
            Example::RIGGED_FACILITY_TAX_RATE,
        );
    }

    private function breakdownOf(StructureTotalCostComparator $comparator, Recipe $recipe, int $runs, ProductionStructure $structure, ?StructureCostMemory $memory = null): StructureCostBreakdown
    {
        return $comparator->breakdownOf($recipe, new Runs($runs), Example::PRODUCT_CATEGORY, $structure, Example::WORKSHOP_SYSTEM_ID, false, $memory);
    }

    private function comparator(array $unitPrices = [Example::MATERIAL_TYPE_ID => Example::MATERIAL_UNIT_PRICE, self::OTHER_MATERIAL_TYPE_ID => self::OTHER_MATERIAL_UNIT_PRICE]): StructureTotalCostComparator
    {
        $this->marketPrices = new RecordingMarketPrices(new InMemoryMarketPrices($unitPrices));
        $this->adjustedPrices = new RecordingAdjustedPrices(new InMemoryAdjustedPrices($unitPrices));

        $this->itemVolumes = new RecordingItemVolumes(new InMemoryItemVolumes([
            Example::MATERIAL_TYPE_ID => Example::MATERIAL_CUBIC_METERS,
            Example::PRODUCT_TYPE_ID => Example::PRODUCT_CUBIC_METERS,
            self::OTHER_MATERIAL_TYPE_ID => 0.2,
            self::OTHER_PRODUCT_TYPE_ID => 150.0,
        ]));

        return new StructureTotalCostComparator(
            $this->marketPrices,
            $this->adjustedPrices,
            Example::costIndices(),
            Example::jumpDistances(),
            $this->itemVolumes,
        );
    }

    private function otherRecipe(): Recipe
    {
        return new Recipe(
            self::OTHER_PRODUCT_TYPE_ID,
            ActivityKind::Manufacturing,
            new OutputPerRun(1),
            [new RecipeMaterial(self::OTHER_MATERIAL_TYPE_ID, new Quantity(400))],
            new Runs(300),
            3600,
        );
    }
}
