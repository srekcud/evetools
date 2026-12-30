<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionCostPerRun;
use App\Industry\Application\InventionRecipe;
use App\Industry\Application\JitaSellPrices;
use App\Industry\Application\JobInstallCostEstimates;
use App\Industry\Application\JobInstallCostEstimator;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Tests\Unit\Industry\Application\Double\InMemoryAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryInventionCatalog;
use App\Tests\Unit\Industry\Application\Double\InMemoryJitaSellPrices;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\ProductionStructures;
use App\Tests\Unit\Industry\Application\Double\RecordingJitaSellPrices;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(InventionCostPerRun::class)]
final class InventionCostPerRunTest extends TestCase
{
    private const int SABRE = 22456;
    private const int THRASHER = 16242;
    private const int THRASHER_BLUEPRINT = 16238;
    private const int RELIC_INTACT = 990_001;
    private const int RELIC_WRECKED = 990_002;
    private const int DATACORE_MECHANICAL_ENGINEERING = 20424;
    private const int DATACORE_MINMATAR_STARSHIP_ENGINEERING = 20172;
    private const int TRITANIUM = 34;
    private const int MORPHITE = 11399;
    private const int HYPERSYNAPTIC_FIBERS = 11478;
    private const int AMARR = 30002187;
    private const int PERIMETER = 30000144;
    private const float FACILITY_TAX_PERCENT = 10.0;
    private const float DELTA = 1e-6;
    private const string MISSING_FACILITY_TAX = 'missing_facility_tax';
    private const string MISSING_COST_INDEX = 'missing_cost_index';
    private const string MISSING_ADJUSTED_PRICE = 'missing_adjusted_price';
    private const string MISSING_PROBABILITY = 'missing_invention_probability';
    private const string MISSING_MARKET_PRICE = 'missing_market_price';
    private const string RELIC_NOT_CHOSEN = 'relic_not_chosen';

    #[Group('issue-124')]
    public function testCostPerRunIsTheCostPerAttemptOverTheProbabilityTimesTheRunsOfTheInventedBlueprint(): void
    {
        $result = $this->inventionCostPerRun()->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertEqualsWithDelta(185964.08, $result['cost'], self::DELTA);
        $this->assertNull($result['unknownReason']);
    }

    #[Group('issue-18')]
    public function testCostPerRunDividesByTheProbabilityWithoutRoundingTheAttemptsToWholeNumbers(): void
    {
        $catalog = $this->catalogInventingTheSabre(baseProbability: 0.34);

        $result = $this->inventionCostPerRun(catalog: $catalog)->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertEqualsWithDelta(136738.294117647, $result['cost'], self::DELTA);
        $this->assertNull($result['unknownReason']);
    }

    #[Group('issue-526')]
    public function testStructureCostRoleBonusAppliesToTheCostIndexTermOfBothInstalls(): void
    {
        $structure = ProductionStructures::raitaru('raitaru');

        $result = $this->inventionCostPerRun()->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, $structure);

        $this->assertEqualsWithDelta(185960.372, $result['cost'], self::DELTA);
        $this->assertNull($result['unknownReason']);
    }

    #[Group('issue-7')]
    public function testInstallsReadTheCostIndicesOfTheRequestedSystemOnly(): void
    {
        $result = $this->inventionCostPerRun()->of(self::SABRE, self::PERIMETER, self::FACILITY_TAX_PERCENT, null);

        $this->assertNull($result['cost']);
        $this->assertSame(self::MISSING_COST_INDEX, $result['unknownReason']);
    }

    #[Group('issue-8')]
    public function testDatacoresArePricedByASingleRequestOfTheirTypeIds(): void
    {
        $sellPrices = new RecordingJitaSellPrices($this->sellPrices());

        $this->inventionCostPerRun(sellPrices: $sellPrices)->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertSame([[self::DATACORE_MECHANICAL_ENGINEERING, self::DATACORE_MINMATAR_STARSHIP_ENGINEERING]], $sellPrices->requests);
    }

    #[Group('issue-8')]
    public function testDatacorePricedAtZeroIsAKnownPrice(): void
    {
        $sellPrices = new InMemoryJitaSellPrices([
            self::DATACORE_MECHANICAL_ENGINEERING => 41300.0,
            self::DATACORE_MINMATAR_STARSHIP_ENGINEERING => 0.0,
        ]);

        $result = $this->inventionCostPerRun(sellPrices: $sellPrices)->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertEqualsWithDelta(50164.08, $result['cost'], self::DELTA);
        $this->assertNull($result['unknownReason']);
    }

    #[Group('issue-124')]
    public function testProductWithoutInventionIsUnknownForItsMissingProbability(): void
    {
        $result = $this->inventionCostPerRun(catalog: new InMemoryInventionCatalog())->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_PROBABILITY], $result);
    }

    #[Group('issue-124')]
    public function testSdeWithoutInventionProbabilityLeavesTheCostUnknown(): void
    {
        $catalog = $this->catalogInventingTheSabre(baseProbability: null);

        $result = $this->inventionCostPerRun(catalog: $catalog)->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_PROBABILITY], $result);
    }

    #[Group('issue-124')]
    public function testDatacoreWithoutPriceLeavesTheCostUnknown(): void
    {
        $sellPrices = new InMemoryJitaSellPrices([self::DATACORE_MINMATAR_STARSHIP_ENGINEERING => 67900.0]);

        $result = $this->inventionCostPerRun(sellPrices: $sellPrices)->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_MARKET_PRICE], $result);
    }

    #[Group('issue-780')]
    public function testWithoutFacilityTaxTheCostIsUnknownForIt(): void
    {
        $result = $this->inventionCostPerRun()->of(self::SABRE, self::AMARR, null, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_FACILITY_TAX], $result);
    }

    #[Group('issue-7')]
    public function testInventionInstallWithoutCostIndexLeavesTheCostUnknown(): void
    {
        $costIndices = [self::AMARR => [ActivityKind::Copying->name => 0.03]];

        $result = $this->inventionCostPerRun(costIndices: $costIndices)->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_COST_INDEX], $result);
    }

    #[Group('issue-331')]
    public function testCopyOfTheT1BlueprintWithoutCostIndexLeavesTheCostUnknown(): void
    {
        $costIndices = [self::AMARR => [ActivityKind::Invention->name => 0.05]];

        $result = $this->inventionCostPerRun(costIndices: $costIndices)->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_COST_INDEX], $result);
    }

    #[Group('issue-7')]
    public function testManufacturingMaterialOfTheT2BlueprintWithoutAdjustedPriceLeavesTheCostUnknown(): void
    {
        $adjustedPrices = $this->adjustedPrices();
        unset($adjustedPrices[self::HYPERSYNAPTIC_FIBERS]);

        $result = $this->inventionCostPerRun(adjustedPrices: $adjustedPrices)->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_ADJUSTED_PRICE], $result);
    }

    #[Group('issue-331')]
    public function testManufacturingMaterialOfTheCopiedT1BlueprintWithoutAdjustedPriceLeavesTheCostUnknown(): void
    {
        $adjustedPrices = $this->adjustedPrices();
        unset($adjustedPrices[self::TRITANIUM]);

        $result = $this->inventionCostPerRun(adjustedPrices: $adjustedPrices)->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_ADJUSTED_PRICE], $result);
    }

    #[Group('issue-7')]
    public function testReasonOfTheInventionInstallComesBeforeTheReasonOfTheCopy(): void
    {
        $adjustedPrices = $this->adjustedPrices();
        unset($adjustedPrices[self::MORPHITE]);
        $costIndices = [self::AMARR => [ActivityKind::Invention->name => 0.05]];

        $result = $this->inventionCostPerRun(adjustedPrices: $adjustedPrices, costIndices: $costIndices)->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_ADJUSTED_PRICE], $result);
    }

    #[Group('issue-7')]
    public function testMissingProbabilityTakesPrecedenceOverMissingMarketPriceAndUnknownInstalls(): void
    {
        $catalog = $this->catalogInventingTheSabre(baseProbability: null);

        $result = $this->inventionCostPerRun(catalog: $catalog, sellPrices: new InMemoryJitaSellPrices([]), costIndices: [])->of(self::SABRE, self::AMARR, null, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_PROBABILITY], $result);
    }

    #[Group('issue-7')]
    public function testMissingMarketPriceTakesPrecedenceOverUnknownInstalls(): void
    {
        $result = $this->inventionCostPerRun(sellPrices: new InMemoryJitaSellPrices([]), costIndices: [])->of(self::SABRE, self::AMARR, null, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::MISSING_MARKET_PRICE], $result);
    }

    #[Group('issue-1752')]
    public function testProductInventedFromRelicsWithoutAChosenRelicIsUnknownInsteadOfTheRelicWithTheMostRuns(): void
    {
        $result = $this->inventionCostPerRun(catalog: $this->catalogInventingTheSabreFromRelics())->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertSame(['cost' => null, 'unknownReason' => self::RELIC_NOT_CHOSEN], $result);
    }

    #[Group('issue-1752')]
    public function testChosenRelicGivesItsOwnRunsAndProbabilityWithoutPricingTheRelicNorAnyCopyMaterial(): void
    {
        $sellPrices = new RecordingJitaSellPrices($this->sellPrices());

        $result = $this->inventionCostPerRun(catalog: $this->catalogInventingTheSabreFromRelics(), sellPrices: $sellPrices)
            ->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null, self::RELIC_WRECKED);

        $this->assertEqualsWithDelta(231945.1, $result['cost'], self::DELTA);
        $this->assertNull($result['unknownReason']);
        $this->assertSame(
            [[self::DATACORE_MECHANICAL_ENGINEERING, self::DATACORE_MINMATAR_STARSHIP_ENGINEERING]],
            $sellPrices->requests,
        );
    }

    #[Group('issue-1752')]
    public function testChosenRelicWithoutMarketPriceDoesNotLeaveTheCostUnknown(): void
    {
        $sellPrices = new InMemoryJitaSellPrices([
            self::DATACORE_MECHANICAL_ENGINEERING => 41300.0,
            self::DATACORE_MINMATAR_STARSHIP_ENGINEERING => 67900.0,
        ]);

        $result = $this->inventionCostPerRun(catalog: $this->catalogInventingTheSabreFromRelics(), sellPrices: $sellPrices)
            ->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null, self::RELIC_WRECKED);

        $this->assertEqualsWithDelta(231945.1, $result['cost'], self::DELTA);
        $this->assertNull($result['unknownReason']);
    }

    #[Group('issue-1752')]
    public function testProductInventedFromAT1BlueprintNeedsNoChosenRelic(): void
    {
        $result = $this->inventionCostPerRun()->of(self::SABRE, self::AMARR, self::FACILITY_TAX_PERCENT, null);

        $this->assertNull($result['unknownReason']);
        $this->assertEqualsWithDelta(185964.08, $result['cost'], self::DELTA);
    }

    #[Group('issue-2056')]
    public function testPreloadAsksTheCatalogForTheInventionsOfTheGivenProductsOnce(): void
    {
        $catalog = $this->createMock(InventionCatalog::class);
        $catalog->expects($this->once())->method('preload')->with([self::SABRE, self::THRASHER]);

        $this->inventionCostPerRun($catalog)->preload([self::SABRE, self::THRASHER]);
    }

    private function inventionCostPerRun(
        ?InventionCatalog $catalog = null,
        ?JitaSellPrices $sellPrices = null,
        ?array $adjustedPrices = null,
        ?array $costIndices = null,
    ): InventionCostPerRun {
        return new InventionCostPerRun(
            $catalog ?? $this->catalogInventingTheSabre(),
            $this->blueprints(),
            $sellPrices ?? $this->sellPrices(),
            new JobInstallCostEstimates(
                new InMemoryAdjustedPrices($adjustedPrices ?? $this->adjustedPrices()),
                new InMemorySystemCostIndices($costIndices ?? [
                    self::AMARR => [ActivityKind::Invention->name => 0.05, ActivityKind::Copying->name => 0.03],
                    self::PERIMETER => [ActivityKind::Manufacturing->name => 0.0734],
                ]),
                new JobInstallCostEstimator(),
            ),
        );
    }

    private function catalogInventingTheSabre(?float $baseProbability = 0.25): InMemoryInventionCatalog
    {
        return new InMemoryInventionCatalog([
            self::SABRE => new InventionRecipe(
                self::THRASHER_BLUEPRINT,
                self::THRASHER,
                $baseProbability,
                new Runs(10),
                [
                    new RecipeMaterial(self::DATACORE_MECHANICAL_ENGINEERING, new Quantity(3)),
                    new RecipeMaterial(self::DATACORE_MINMATAR_STARSHIP_ENGINEERING, new Quantity(5)),
                ],
            ),
        ]);
    }

    private function catalogInventingTheSabreFromRelics(): InMemoryInventionCatalog
    {
        $relicRecipe = static fn (int $relicTypeId, float $baseProbability, int $baseRuns): InventionRecipe => new InventionRecipe(
            $relicTypeId,
            null,
            $baseProbability,
            new Runs($baseRuns),
            [
                new RecipeMaterial($relicTypeId, new Quantity(1)),
                new RecipeMaterial(self::DATACORE_MECHANICAL_ENGINEERING, new Quantity(3)),
                new RecipeMaterial(self::DATACORE_MINMATAR_STARSHIP_ENGINEERING, new Quantity(5)),
            ],
        );

        return new InMemoryInventionCatalog([], [
            self::SABRE => [
                $relicRecipe(self::RELIC_INTACT, 0.25, 20),
                $relicRecipe(self::RELIC_WRECKED, 0.5, 4),
            ],
        ]);
    }

    private function blueprints(): InMemoryBlueprintCatalog
    {
        return new InMemoryBlueprintCatalog(
            new Recipe(
                self::SABRE,
                ActivityKind::Manufacturing,
                new OutputPerRun(1),
                [
                    new RecipeMaterial(self::MORPHITE, new Quantity(3)),
                    new RecipeMaterial(self::HYPERSYNAPTIC_FIBERS, new Quantity(7)),
                ],
                new Runs(30),
                3600,
            ),
            new Recipe(
                self::THRASHER,
                ActivityKind::Manufacturing,
                new OutputPerRun(1),
                [new RecipeMaterial(self::TRITANIUM, new Quantity(50000))],
                new Runs(30),
                1800,
            ),
        );
    }

    private function sellPrices(): InMemoryJitaSellPrices
    {
        return new InMemoryJitaSellPrices([
            self::DATACORE_MECHANICAL_ENGINEERING => 41300.0,
            self::DATACORE_MINMATAR_STARSHIP_ENGINEERING => 67900.0,
            self::RELIC_WRECKED => 2_000_000.0,
            self::RELIC_INTACT => 9_000_000.0,
        ]);
    }

    /**
     * @return array<int, float>
     */
    private function adjustedPrices(): array
    {
        return [
            self::MORPHITE => 8_000.0,
            self::HYPERSYNAPTIC_FIBERS => 15_000.0,
            self::TRITANIUM => 6.0,
        ];
    }
}
