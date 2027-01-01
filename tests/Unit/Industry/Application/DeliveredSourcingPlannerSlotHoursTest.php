<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\BuildSlotHours;
use App\Industry\Application\CourierHub;
use App\Industry\Application\DeliveredSourcing;
use App\Industry\Application\DeliveredSourcingLine;
use App\Industry\Application\DeliveredSourcingOption;
use App\Industry\Application\DeliveredSourcingPlanner;
use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\SlotHourFigure;
use App\Industry\Application\SlotHourMeasure;
use App\Industry\Application\SlotHourPricing;
use App\Industry\Application\SlotHourSkills;
use App\Industry\Application\SourcingChoice;
use App\Industry\Application\SourcingValuation;
use App\Industry\Application\StructureChoice;
use App\Industry\Application\StructureChoiceStatus;
use App\Industry\Application\WorkTypeClassifier;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Cost;
use App\Industry\Domain\Intermediate;
use App\Industry\Domain\Isk;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Tests\Unit\Industry\Application\Double\FixedJobInstallationCosts;
use App\Tests\Unit\Industry\Application\Double\InMemoryItemVolumes;
use App\Tests\Unit\Industry\Application\Double\InMemoryMarketPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemoryShipProducts;
use App\Tests\Unit\Industry\Application\Double\InMemoryStructureMarketPrices;
use App\Tests\Unit\Industry\Application\Double\PlannedProductionsByPurchases;
use App\Tests\Unit\Industry\Application\Double\ProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeliveredSourcingPlanner::class)]
#[CoversClass(DeliveredSourcingLine::class)]
#[CoversClass(DeliveredSourcingOption::class)]
#[CoversClass(SourcingValuation::class)]
#[CoversClass(SlotHourPricing::class)]
#[CoversClass(SlotHourSkills::class)]
#[CoversClass(SlotHourMeasure::class)]
#[CoversClass(SlotHourFigure::class)]
final class DeliveredSourcingPlannerSlotHoursTest extends TestCase
{
    private const int TARGET_PRODUCT = 12005;
    private const int COMPONENT = 11538;
    private const int LEAF = 16633;
    private const int COMPONENT_RUNS = 10;
    private const float BASE_MATERIALS_PER_COMPONENT_BUILD = 900_000.0;
    private const float JITA_PRICE_OF_THE_COMPONENTS = 1_000_000.0;
    private const int HUB_SYSTEM_ID = 30_000_772;

    public function testAComponentSaving100kIskForTenSlotHoursAt50kIskPerHourIsBought(): void
    {
        $result = $this->plan(new SlotHourPricing(new Isk(50_000.0), new SlotHourSkills(0, 0, null)));

        $line = $this->componentLineOf($result);
        self::assertSame(SourcingChoice::Jita, $line->recommended);
        self::assertTrue($line->bought);
        self::assertSame([self::COMPONENT], $result->boughtTypeIds);
    }

    public function testTheSlotHoursAndTheirCostAreCarriedByTheBuildOptionWithoutChangingItsTotal(): void
    {
        $result = $this->plan(new SlotHourPricing(new Isk(50_000.0), new SlotHourSkills(0, 0, null)));

        $build = $this->componentLineOf($result)->option(SourcingChoice::Build);
        self::assertNotNull($build);
        self::assertSame(10.0, $build->slotHours);
        self::assertSame(500_000.0, $build->slotCost?->amount);
        self::assertSame(self::BASE_MATERIALS_PER_COMPONENT_BUILD, $build->total->amount()->amount);
    }

    public function testAComponentSavingMoreThanItsSlotHoursAreWorthStaysBuilt(): void
    {
        $result = $this->plan(new SlotHourPricing(new Isk(5_000.0), new SlotHourSkills(0, 0, null)));

        $line = $this->componentLineOf($result);
        self::assertSame(SourcingChoice::Build, $line->recommended);
        self::assertFalse($line->bought);
        self::assertSame([], $result->boughtTypeIds);
    }

    public function testWithoutTheOptionTheDecisionIsTheIskOnlyOneAndCarriesNoSlotFigure(): void
    {
        $result = $this->plan(null);

        $line = $this->componentLineOf($result);
        $build = $line->option(SourcingChoice::Build);
        self::assertSame(SourcingChoice::Build, $line->recommended);
        self::assertNotNull($build);
        self::assertNull($build->slotHours);
        self::assertNull($build->slotCost);
    }

    public function testUnknownSlotHoursLeaveTheComparisonInIskAndCarryNoSlotFigure(): void
    {
        $result = $this->plan(new SlotHourPricing(new Isk(50_000.0), new SlotHourSkills(null, null, null)));

        $line = $this->componentLineOf($result);
        $build = $line->option(SourcingChoice::Build);
        self::assertSame(SourcingChoice::Build, $line->recommended);
        self::assertNotNull($build);
        self::assertNull($build->slotHours);
        self::assertNull($build->slotCost);
    }

    public function testAnExplicitBuyOrBuildChoiceOfTheProjectStillWinsOverTheSlotHourRecommendation(): void
    {
        $result = $this->plan(new SlotHourPricing(new Isk(50_000.0), new SlotHourSkills(0, 0, null)), [self::COMPONENT => false]);

        $line = $this->componentLineOf($result);
        self::assertSame(SourcingChoice::Jita, $line->recommended);
        self::assertFalse($line->bought);
    }

    public function testWithoutTheDurationCalculatorThePricingFindsNoHoursAndTheComparisonStaysInIsk(): void
    {
        $result = $this->plan(new SlotHourPricing(new Isk(50_000.0), new SlotHourSkills(0, 0, null)), withDurations: false);

        $line = $this->componentLineOf($result);
        $build = $line->option(SourcingChoice::Build);
        self::assertSame(SourcingChoice::Build, $line->recommended);
        self::assertNotNull($build);
        self::assertNull($build->slotHours);
        self::assertNull($build->slotCost);
    }

    public function testAFreeSlotHourLeavesTheTotalsUntouchedAndTheTieGoesToBuilding(): void
    {
        $result = $this->plan(new SlotHourPricing(new Isk(0.0), new SlotHourSkills(0, 0, null)));

        $line = $this->componentLineOf($result);
        self::assertSame(SourcingChoice::Build, $line->recommended);
        self::assertSame(0.0, $line->option(SourcingChoice::Build)?->slotCost?->amount);
    }

    public function testTheHoursOfAComponentBuiltByTwoJobsAreTheirSum(): void
    {
        $result = $this->plan(new SlotHourPricing(new Isk(50_000.0), new SlotHourSkills(0, 0, null)), componentRunsByJob: [6, 4]);

        $build = $this->componentLineOf($result)->option(SourcingChoice::Build);
        self::assertSame(10.0, $build?->slotHours);
        self::assertSame(500_000.0, $build->slotCost?->amount);
    }

    public function testAJobWithoutRecipeGivesUnknownHoursNeverZero(): void
    {
        $measure = new SlotHourMeasure(
            new SlotHourPricing(new Isk(50_000.0), new SlotHourSkills(0, 0, null)),
            new BuildSlotHours(new InMemoryRigCategories()),
            new InMemoryBlueprintCatalog(),
        );

        self::assertNull($measure->figureOf([$this->job(self::COMPONENT, 10, [])], null));
    }

    /**
     * @param array<int, bool> $buys
     * @param list<int>        $componentRunsByJob
     */
    private function plan(?SlotHourPricing $slotHourPricing, array $buys = [], bool $withDurations = true, array $componentRunsByJob = [self::COMPONENT_RUNS]): DeliveredSourcing
    {
        $targetJob = $this->job(self::TARGET_PRODUCT, 1, [self::COMPONENT => 10]);
        $componentJobs = array_map(fn (int $runs): Job => $this->job(self::COMPONENT, $runs, [self::LEAF => 100 / \count($componentRunsByJob)]), $componentRunsByJob);
        $allBuilt = new PlannedProduction(
            new Plan(
                [$targetJob, ...$componentJobs],
                [self::LEAF => new Quantity(100)],
                [self::COMPONENT => new Intermediate(new Quantity(10), new Quantity(0), new Quantity(10), new Quantity(0), $componentJobs)],
            ),
            $this->stationChoices(),
        );
        $componentBought = new PlannedProduction(new Plan([$targetJob], [self::COMPONENT => new Quantity(10)], []), $this->stationChoices());
        $replans = new PlannedProductionsByPurchases(['' => $allBuilt, (string) self::COMPONENT => $componentBought]);

        $planner = new DeliveredSourcingPlanner(
            new InMemoryBlueprintCatalog(
                new Recipe(self::TARGET_PRODUCT, ActivityKind::Manufacturing, new OutputPerRun(1), [], new Runs(300), 3600),
                new Recipe(self::COMPONENT, ActivityKind::Manufacturing, new OutputPerRun(1), [], new Runs(300), 3600),
            ),
            new FixedJobInstallationCosts([self::TARGET_PRODUCT => Cost::known(new Isk(0.0)), self::COMPONENT => Cost::known(new Isk(0.0))]),
            new InMemoryMarketPrices([self::LEAF => self::BASE_MATERIALS_PER_COMPONENT_BUILD / 100, self::COMPONENT => self::JITA_PRICE_OF_THE_COMPONENTS / 10]),
            new InMemoryStructureMarketPrices([], null, []),
            new InMemoryItemVolumes([self::LEAF => 0.0, self::COMPONENT => 0.0]),
            new WorkTypeClassifier(new InMemoryShipProducts()),
            $withDurations ? new BuildSlotHours(new InMemoryRigCategories()) : null,
        );

        return $planner->plan(
            $allBuilt,
            $replans->closure(),
            new FavoriteSystems(self::HUB_SYSTEM_ID, self::HUB_SYSTEM_ID, new CourierHub(self::HUB_SYSTEM_ID, 800.0, 0.0)),
            null,
            null,
            [self::TARGET_PRODUCT],
            $buys,
            [],
            $slotHourPricing,
        );
    }

    /**
     * @return array<string, StructureChoice>
     */
    private function stationChoices(): array
    {
        $station = ProductionStructures::raitaru('S1', solarSystemId: self::HUB_SYSTEM_ID);
        $choices = [];
        foreach ([self::TARGET_PRODUCT, self::COMPONENT] as $productTypeId) {
            $choices[PlannedProduction::choiceKey($productTypeId, ActivityKind::Manufacturing)] = new StructureChoice($station, StructureChoiceStatus::Assigned, Multiplier::one());
        }

        return $choices;
    }

    /**
     * @param array<int, int> $materialQuantities
     */
    private function job(int $productTypeId, int $runs, array $materialQuantities): Job
    {
        return new Job(
            $productTypeId,
            ActivityKind::Manufacturing,
            new Runs($runs),
            new MaterialEfficiency(0),
            new TimeEfficiency(0),
            array_map(static fn (int $quantity): Quantity => new Quantity($quantity), $materialQuantities),
        );
    }

    private function componentLineOf(DeliveredSourcing $result): DeliveredSourcingLine
    {
        foreach ($result->lines as $line) {
            if (self::COMPONENT === $line->typeId) {
                return $line;
            }
        }

        self::fail('No line for the component.');
    }
}
