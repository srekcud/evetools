<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\JobInstallCostEstimator;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StructureType;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\SecurityClass;
use App\Tests\Unit\Industry\Application\Double\ProductionStructures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(JobInstallCostEstimator::class)]
final class JobInstallCostEstimatorTest extends TestCase
{
    private const NITROGEN_FUEL_BLOCK_MATERIALS = [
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
    private const ADJUSTED_PRICE_DIVISOR = 1_000.0;
    private const NITROGEN_FUEL_BLOCK_EIV = 17_031.184;
    private const MORPHITE = 11399;
    private const MORPHITE_ADJUSTED_PRICE = 10_000_000.0;
    private const ROBOTICS = 9848;
    private const COOLANT = 3683;
    private const MANUFACTURING_COST_INDEX = 0.05;
    private const REACTION_COST_INDEX = 0.04;
    private const INVENTION_COST_INDEX = 0.08;
    private const COPYING_COST_INDEX = 0.02;
    private const BLUEPRINT_MATERIAL_ADJUSTED_PRICE = 5_000_000.0;
    private const FACILITY_TAX_PERCENT = 10.0;

    private JobInstallCostEstimator $estimator;

    protected function setUp(): void
    {
        $this->estimator = new JobInstallCostEstimator();
    }

    public function testFixtureEivOfNitrogenFuelBlockIsSeventeenThousandThirtyOneAndChange(): void
    {
        $eiv = 0.0;
        foreach ($this->nitrogenFuelBlockMaterials() as $material) {
            $eiv += $material['quantity'] * $this->nitrogenFuelBlockAdjustedPrices()[$material['materialTypeId']];
        }

        $this->assertEqualsWithDelta(self::NITROGEN_FUEL_BLOCK_EIV, $eiv, 1e-6);
    }

    public function testManufacturingInstallCostAddsCostIndexFacilityTaxAndSccSurchargeOnTheEiv(): void
    {
        $estimate = $this->estimator->estimate(
            $this->nitrogenFuelBlockMaterials(),
            $this->nitrogenFuelBlockAdjustedPrices(),
            self::MANUFACTURING_COST_INDEX,
            1,
            ActivityKind::Manufacturing,
            self::FACILITY_TAX_PERCENT,
        );

        $this->assertEqualsWithDelta(3235.92496, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    #[Group('issue-526')]
    public function testStructureCostRoleBonusLowersTheCostIndexTermOfAManufacturingJobOnly(): void
    {
        $estimate = $this->estimator->estimate(
            $this->nitrogenFuelBlockMaterials(),
            $this->nitrogenFuelBlockAdjustedPrices(),
            self::MANUFACTURING_COST_INDEX,
            1,
            ActivityKind::Manufacturing,
            self::FACILITY_TAX_PERCENT,
            $this->sotiyoWithLaboratoryRig(),
        );

        $this->assertEqualsWithDelta(3193.347, $estimate['cost'], 1e-6);
    }

    #[Group('issue-526')]
    public function testLaboratoryRigLowersTheCostIndexTermOfCopyingAndInvention(): void
    {
        $copying = $this->estimator->estimate($this->nitrogenFuelBlockMaterials(), $this->nitrogenFuelBlockAdjustedPrices(), self::COPYING_COST_INDEX, 1, ActivityKind::Copying, self::FACILITY_TAX_PERCENT, $this->sotiyoWithLaboratoryRig());
        $invention = $this->estimator->estimate($this->nitrogenFuelBlockMaterials(), $this->nitrogenFuelBlockAdjustedPrices(), self::INVENTION_COST_INDEX, 1, ActivityKind::Invention, self::FACILITY_TAX_PERCENT, $this->sotiyoWithLaboratoryRig());

        $this->assertEqualsWithDelta(52.52825894, $copying['cost'], 1e-6);
        $this->assertEqualsWithDelta(67.05109016, $invention['cost'], 1e-6);
    }

    #[Group('issue-780')]
    public function testUnsetFacilityTaxLeavesTheInstallCostUnknownNeverZero(): void
    {
        $estimate = $this->estimator->estimate(
            $this->nitrogenFuelBlockMaterials(),
            $this->nitrogenFuelBlockAdjustedPrices(),
            self::MANUFACTURING_COST_INDEX,
            1,
            ActivityKind::Manufacturing,
            null,
        );

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_facility_tax', $estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    #[Group('issue-780')]
    public function testFacilityTaxSetToZeroIsARealZeroPercentAndStillAddsTheSccSurcharge(): void
    {
        $estimate = $this->estimator->estimate(
            $this->nitrogenFuelBlockMaterials(),
            $this->nitrogenFuelBlockAdjustedPrices(),
            self::MANUFACTURING_COST_INDEX,
            1,
            ActivityKind::Manufacturing,
            0.0,
        );

        $this->assertEqualsWithDelta(1532.80656, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    #[Group('issue-780')]
    public function testMissingCostIndexTakesPrecedenceOverAnUnsetFacilityTax(): void
    {
        $estimate = $this->estimator->estimate(
            $this->nitrogenFuelBlockMaterials(),
            $this->nitrogenFuelBlockAdjustedPrices(),
            null,
            1,
            ActivityKind::Manufacturing,
            null,
        );

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_cost_index', $estimate['unknownReason']);
    }

    #[Group('issue-780')]
    public function testMissingAdjustedPriceTakesPrecedenceOverAnUnsetFacilityTax(): void
    {
        $adjustedPrices = $this->nitrogenFuelBlockAdjustedPrices();
        unset($adjustedPrices[self::ROBOTICS]);

        $estimate = $this->estimator->estimate(
            $this->nitrogenFuelBlockMaterials(),
            $adjustedPrices,
            self::MANUFACTURING_COST_INDEX,
            1,
            ActivityKind::Manufacturing,
            null,
        );

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_adjusted_price', $estimate['unknownReason']);
        $this->assertSame([self::ROBOTICS], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testReactionInstallCostUsesTheGivenCostIndex(): void
    {
        $estimate = $this->estimator->estimate(
            $this->nitrogenFuelBlockMaterials(),
            $this->nitrogenFuelBlockAdjustedPrices(),
            self::REACTION_COST_INDEX,
            1,
            ActivityKind::Reaction,
            self::FACILITY_TAX_PERCENT,
        );

        $this->assertEqualsWithDelta(3065.61312, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testInstallCostOfSeveralRunsMultipliesTheEivByTheRuns(): void
    {
        $estimate = $this->estimator->estimate(
            $this->nitrogenFuelBlockMaterials(),
            $this->nitrogenFuelBlockAdjustedPrices(),
            self::MANUFACTURING_COST_INDEX,
            3,
            ActivityKind::Manufacturing,
            0.0,
        );

        $this->assertEqualsWithDelta(4598.41968, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
    }

    public function testInventionOfOneMaterialOfTenMillionAdjustedPriceMatchesTheReferenceVector(): void
    {
        $estimate = $this->estimator->estimate(
            [['materialTypeId' => self::MORPHITE, 'quantity' => 1]],
            [self::MORPHITE => self::MORPHITE_ADJUSTED_PRICE],
            self::INVENTION_COST_INDEX,
            1,
            ActivityKind::Invention,
            5.0,
        );

        $this->assertEqualsWithDelta(34_000.0, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testMissingCostIndexLeavesTheInstallCostUnknown(): void
    {
        $estimate = $this->estimator->estimate(
            $this->nitrogenFuelBlockMaterials(),
            $this->nitrogenFuelBlockAdjustedPrices(),
            null,
            1,
            ActivityKind::Manufacturing,
            self::FACILITY_TAX_PERCENT,
        );

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_cost_index', $estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testMissingAdjustedPriceLeavesTheInstallCostUnknownAndListsTheTypeId(): void
    {
        $adjustedPrices = $this->nitrogenFuelBlockAdjustedPrices();
        unset($adjustedPrices[self::ROBOTICS]);

        $estimate = $this->estimator->estimate(
            $this->nitrogenFuelBlockMaterials(),
            $adjustedPrices,
            self::MANUFACTURING_COST_INDEX,
            1,
            ActivityKind::Manufacturing,
            self::FACILITY_TAX_PERCENT,
        );

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_adjusted_price', $estimate['unknownReason']);
        $this->assertSame([self::ROBOTICS], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testMissingCostIndexTakesPrecedenceOverMissingAdjustedPriceAndTheTypeIdsAreListedOnceInAscendingOrder(): void
    {
        $adjustedPrices = $this->nitrogenFuelBlockAdjustedPrices();
        unset($adjustedPrices[self::ROBOTICS], $adjustedPrices[self::COOLANT]);
        $materialsWithRoboticsTwice = [
            ...array_reverse($this->nitrogenFuelBlockMaterials()),
            ['materialTypeId' => self::ROBOTICS, 'quantity' => 2],
        ];

        $estimate = $this->estimator->estimate(
            $materialsWithRoboticsTwice,
            $adjustedPrices,
            null,
            1,
            ActivityKind::Manufacturing,
            self::FACILITY_TAX_PERCENT,
        );

        $this->assertNull($estimate['cost']);
        $this->assertSame('missing_cost_index', $estimate['unknownReason']);
        $this->assertSame([self::COOLANT, self::ROBOTICS], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testCopyingOfTenRunsMatchesTheReferenceVectorWithTheSccSurcharge(): void
    {
        $estimate = $this->estimator->estimate(
            [['materialTypeId' => self::MORPHITE, 'quantity' => 1]],
            [self::MORPHITE => self::BLUEPRINT_MATERIAL_ADJUSTED_PRICE],
            self::COPYING_COST_INDEX,
            10,
            ActivityKind::Copying,
            0.0,
        );

        $this->assertEqualsWithDelta(60_000.0, $estimate['cost'], 1e-6);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testCopyingFacilityTaxIsAddedOnTheJobCostBaseInsteadOfMultiplyingTheCostIndexTerm(): void
    {
        $estimate = $this->estimator->estimate(
            [['materialTypeId' => self::MORPHITE, 'quantity' => 1]],
            [self::MORPHITE => self::BLUEPRINT_MATERIAL_ADJUSTED_PRICE],
            self::COPYING_COST_INDEX,
            10,
            ActivityKind::Copying,
            5.0,
        );

        $this->assertEqualsWithDelta(110_000.0, $estimate['cost'], 1e-6);
    }

    public function testBlueprintWithoutMaterialHasAnInstallCostOfZero(): void
    {
        $estimate = $this->estimator->estimate([], [], self::MANUFACTURING_COST_INDEX, 1, ActivityKind::Manufacturing, self::FACILITY_TAX_PERCENT);

        $this->assertSame(0.0, $estimate['cost']);
        $this->assertNull($estimate['unknownReason']);
        $this->assertSame([], $estimate['missingAdjustedPriceTypeIds']);
    }

    public function testMaterialResearchActivityIsNotSupported(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported install cost activity "ResearchMaterial".');

        $this->estimator->estimate($this->nitrogenFuelBlockMaterials(), $this->nitrogenFuelBlockAdjustedPrices(), self::MANUFACTURING_COST_INDEX, 1, ActivityKind::ResearchMaterial, self::FACILITY_TAX_PERCENT);
    }

    public function testTimeResearchActivityIsNotSupported(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported install cost activity "ResearchTime".');

        $this->estimator->estimate($this->nitrogenFuelBlockMaterials(), $this->nitrogenFuelBlockAdjustedPrices(), self::MANUFACTURING_COST_INDEX, 1, ActivityKind::ResearchTime, self::FACILITY_TAX_PERCENT);
    }

    public function testUnknownReasonsAreCarriedByTheEstimator(): void
    {
        $this->assertSame('missing_cost_index', JobInstallCostEstimator::UNKNOWN_REASON_MISSING_COST_INDEX);
        $this->assertSame('missing_adjusted_price', JobInstallCostEstimator::UNKNOWN_REASON_MISSING_ADJUSTED_PRICE);
        $this->assertSame('missing_facility_tax', JobInstallCostEstimator::UNKNOWN_REASON_MISSING_FACILITY_TAX);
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

    private function nitrogenFuelBlockMaterials(): array
    {
        $materials = [];
        foreach (self::NITROGEN_FUEL_BLOCK_MATERIALS as $typeId => $quantity) {
            $materials[] = ['materialTypeId' => $typeId, 'quantity' => $quantity];
        }

        return $materials;
    }

    private function nitrogenFuelBlockAdjustedPrices(): array
    {
        $adjustedPrices = [];
        foreach (array_keys(self::NITROGEN_FUEL_BLOCK_MATERIALS) as $typeId) {
            $adjustedPrices[$typeId] = $typeId / self::ADJUSTED_PRICE_DIVISOR;
        }

        return $adjustedPrices;
    }
}
