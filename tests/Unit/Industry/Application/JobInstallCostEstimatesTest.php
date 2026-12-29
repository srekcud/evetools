<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\JobInstallCostEstimates;
use App\Industry\Application\JobInstallCostEstimator;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StructureType;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\SecurityClass;
use App\Tests\Unit\Industry\Application\Double\InMemoryAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\ProductionStructures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(JobInstallCostEstimates::class)]
final class JobInstallCostEstimatesTest extends TestCase
{
    private const int JITA = 30000142;
    private const int PERIMETER = 30000144;
    private const int SYSTEM_WITHOUT_COST_INDEX = 30002510;
    private const int ROBOTICS = 9848;
    private const int COOLANT = 3683;
    private const int MORPHITE = 11399;
    private const array NITROGEN_FUEL_BLOCK_MATERIALS = [
        44 => 4,
        3683 => 22,
        3689 => 4,
        9832 => 9,
        9848 => 1,
        16272 => 170,
        16273 => 350,
        16275 => 20,
        17888 => 450,
    ];
    private const float ADJUSTED_PRICE_DIVISOR = 1_000.0;
    private const float MORPHITE_ADJUSTED_PRICE = 10_000_000.0;
    private const float JITA_INVENTION_COST_INDEX = 0.08;
    private const float JITA_MANUFACTURING_COST_INDEX = 0.05;
    private const float JITA_REACTION_COST_INDEX = 0.04;
    private const float PERIMETER_MANUFACTURING_COST_INDEX = 0.0734;
    private const float FACILITY_TAX_PERCENT = 10.0;

    public function testNitrogenFuelBlockWithEveryInputKnownAddsSystemFacilityTaxAndSccSurchargeOnTheBase(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 1, self::JITA, ActivityKind::Manufacturing, self::FACILITY_TAX_PERCENT);

        $this->assertEqualsWithDelta(3235.92496, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testBaseIsMultipliedByRunsWithAZeroFacilityTaxAndTheSccSurcharge(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 3, self::JITA, ActivityKind::Manufacturing, 0.0);

        $this->assertEqualsWithDelta(4598.41968, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    #[Group('issue-780')]
    public function testUnsetFacilityTaxLeavesTheInstallCostUnknownNeverZero(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 1, self::JITA, ActivityKind::Manufacturing, null);

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_facility_tax', $estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testReactionUsesTheReactionCostIndex(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 1, self::JITA, ActivityKind::Reaction, self::FACILITY_TAX_PERCENT);

        $this->assertEqualsWithDelta(3065.61312, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testFacilityTaxSetToZeroIsKnownAndAddsTheSccSurcharge(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 1, self::JITA, ActivityKind::Manufacturing, 0.0);

        $this->assertEqualsWithDelta(1532.80656, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
    }

    public function testInstallCostIsUnknownWhenAMaterialHasNoAdjustedPrice(): void
    {
        $estimate = $this->estimates(typeIdsWithoutAdjustedPrice: [self::ROBOTICS])->estimate($this->nitrogenFuelBlockMaterials(), 1, self::JITA, ActivityKind::Manufacturing, self::FACILITY_TAX_PERCENT);

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_adjusted_price', $estimate['unknownReason']);
        $this->assertSame([self::ROBOTICS], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testEachMissingAdjustedPriceTypeIdIsListedOnceInAscendingOrder(): void
    {
        $materialsWithRoboticsTwice = [
            ...array_reverse($this->nitrogenFuelBlockMaterials()),
            ['materialTypeId' => self::ROBOTICS, 'quantity' => 2],
        ];

        $estimate = $this->estimates(typeIdsWithoutAdjustedPrice: [self::ROBOTICS, self::COOLANT])->estimate($materialsWithRoboticsTwice, 1, self::JITA, ActivityKind::Manufacturing, self::FACILITY_TAX_PERCENT);

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_adjusted_price', $estimate['unknownReason']);
        $this->assertSame([self::COOLANT, self::ROBOTICS], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testInstallCostIsUnknownWhenTheSystemHasNoCostIndex(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 1, self::SYSTEM_WITHOUT_COST_INDEX, ActivityKind::Manufacturing, self::FACILITY_TAX_PERCENT);

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_cost_index', $estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testInstallCostIsUnknownWhenTheSystemHasNoCostIndexForTheActivity(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 1, self::PERIMETER, ActivityKind::Reaction, self::FACILITY_TAX_PERCENT);

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_cost_index', $estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testMissingCostIndexIsReportedBeforeMissingAdjustedPriceAndTheTypeIdsAreStillListed(): void
    {
        $estimate = $this->estimates(typeIdsWithoutAdjustedPrice: [self::ROBOTICS])->estimate($this->nitrogenFuelBlockMaterials(), 1, self::SYSTEM_WITHOUT_COST_INDEX, ActivityKind::Manufacturing, self::FACILITY_TAX_PERCENT);

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_cost_index', $estimate['unknownReason']);
        $this->assertSame([self::ROBOTICS], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testBlueprintWithoutMaterialHasAnInstallCostOfZero(): void
    {
        $estimate = $this->estimates()->estimate([], 1, self::JITA, ActivityKind::Manufacturing, self::FACILITY_TAX_PERCENT);

        $this->assertSame(0.0, $estimate['cost']);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testInventionAddsSystemFacilityTaxAndSccSurchargeOnTheBase(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 1, self::JITA, ActivityKind::Invention, self::FACILITY_TAX_PERCENT);

        $this->assertEqualsWithDelta(74.9372096, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testInventionWithAZeroFacilityTaxStillAddsSccSurcharge(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 1, self::JITA, ActivityKind::Invention, 0.0);

        $this->assertEqualsWithDelta(40.8748416, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testInventionOfOneMaterialOfTenMillionAdjustedPriceMatchesTheReferenceVector(): void
    {
        $estimate = $this->estimates()->estimate([['materialTypeId' => self::MORPHITE, 'quantity' => 1]], 1, self::JITA, ActivityKind::Invention, 5.0);

        $this->assertEqualsWithDelta(34_000.0, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testInventionIsUnknownWhenTheSystemHasNoInventionCostIndex(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 1, self::PERIMETER, ActivityKind::Invention, self::FACILITY_TAX_PERCENT);

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_cost_index', $estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    #[Group('issue-526')]
    public function testStructureCostRoleBonusLowersTheCostIndexTermOfAManufacturingJob(): void
    {
        $estimate = $this->estimates()->estimate($this->nitrogenFuelBlockMaterials(), 1, self::JITA, ActivityKind::Manufacturing, self::FACILITY_TAX_PERCENT, $this->sotiyoWithLaboratoryRig());

        $this->assertEqualsWithDelta(3193.347, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
    }

    /**
     * @param list<int> $typeIdsWithoutAdjustedPrice
     */
    private function estimates(array $typeIdsWithoutAdjustedPrice = []): JobInstallCostEstimates
    {
        $adjustedPrices = [self::MORPHITE => self::MORPHITE_ADJUSTED_PRICE];
        foreach (array_keys(self::NITROGEN_FUEL_BLOCK_MATERIALS) as $typeId) {
            if (!in_array($typeId, $typeIdsWithoutAdjustedPrice, true)) {
                $adjustedPrices[$typeId] = $typeId / self::ADJUSTED_PRICE_DIVISOR;
            }
        }

        return new JobInstallCostEstimates(
            new InMemoryAdjustedPrices($adjustedPrices),
            new InMemorySystemCostIndices([
                self::JITA => [
                    ActivityKind::Manufacturing->name => self::JITA_MANUFACTURING_COST_INDEX,
                    ActivityKind::Reaction->name => self::JITA_REACTION_COST_INDEX,
                    ActivityKind::Invention->name => self::JITA_INVENTION_COST_INDEX,
                ],
                self::PERIMETER => [
                    ActivityKind::Manufacturing->name => self::PERIMETER_MANUFACTURING_COST_INDEX,
                ],
            ]),
            new JobInstallCostEstimator(),
        );
    }

    /**
     * @return list<array{materialTypeId: int, quantity: int}>
     */
    private function nitrogenFuelBlockMaterials(): array
    {
        $materials = [];
        foreach (self::NITROGEN_FUEL_BLOCK_MATERIALS as $typeId => $quantity) {
            $materials[] = ['materialTypeId' => $typeId, 'quantity' => $quantity];
        }

        return $materials;
    }

    private function sotiyoWithLaboratoryRig(): ProductionStructure
    {
        return new ProductionStructure(
            'sotiyo',
            StructureType::EngineeringComplex,
            SecurityClass::NullSec,
            30_002_187,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new Multiplier(ProductionStructures::ENGINEERING_COMPLEX_MATERIAL_ROLE_BONUS),
            [],
            new Multiplier(ProductionStructures::SOTIYO_COST_ROLE_BONUS),
            self::FACILITY_TAX_PERCENT / 100.0,
            scienceRigs: ProductionStructures::laboratoryRigs(null, 12.0),
        );
    }
}
