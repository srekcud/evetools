<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\CourierHub;
use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\MaterialSourcingComparator;
use App\Industry\Application\MaterialToSource;
use App\Industry\Application\OreMixDirectLine;
use App\Industry\Application\OreMixOreLine;
use App\Industry\Application\OreMixPlan;
use App\Industry\Application\OreMixPlanner;
use App\Industry\Application\OreMixSurplusLine;
use App\Industry\Application\OreMixUnavailableReason;
use App\Industry\Application\ReprocessableOre;
use App\Industry\Application\SourcingSide;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Cost;
use App\Industry\Domain\MissingData;
use App\Industry\Domain\Quantity;
use App\Tests\Unit\Industry\Application\Double\InMemoryAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryItemVolumes;
use App\Tests\Unit\Industry\Application\Double\InMemoryJitaBuyPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryJumpDistances;
use App\Tests\Unit\Industry\Application\Double\InMemoryMarketPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryReprocessableOres;
use App\Tests\Unit\Industry\Application\Double\InMemoryStructureMarketPrices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(OreMixPlanner::class)]
#[CoversClass(OreMixPlan::class)]
#[Group('issue-1804')]
final class OreMixPlannerTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int MEGACYTE = 40;
    private const int COMPRESSED_VELDSPAR = 28_430;
    private const int COMPRESSED_SCORDITE = 28_429;
    private const int COMPRESSED_PYROXERES = 28_424;
    private const int SIMPLE_ORE_PROCESSING = 60_377;
    private const int COHERENT_ORE_PROCESSING = 60_378;
    private const int WORKSHOP_SYSTEM_ID = 30_009_001;
    private const float DELTA = 0.01;

    public function testWithoutAnyKnownYieldTheOreMixIsAbsentAndTheMineralsPlanIsUnchanged(): void
    {
        $plan = $this->plan([$this->minerals(self::TRITANIUM, 90_000)], yields: []);

        self::assertSame(OreMixUnavailableReason::NoKnownYield, $plan->unavailableReason);
        self::assertNull($plan->oreMix);
        self::assertEqualsWithDelta([540_000.0, 900.0], [$plan->minerals->deliveredCost->amount()->amount, $plan->minerals->volume], self::DELTA);
    }

    public function testAnEmptyMineralBasketHasNoOreMix(): void
    {
        $plan = $this->plan([], yields: [self::SIMPLE_ORE_PROCESSING => 0.75]);

        self::assertSame(OreMixUnavailableReason::NoMineral, $plan->unavailableReason);
        self::assertNull($plan->oreMix);
    }

    public function testExampleE2AnOreCheaperThanTheDirectPurchaseCoversTheMineralWithAMuchSmallerVolume(): void
    {
        $plan = $this->plan([$this->minerals(self::TRITANIUM, 90_000)]);

        self::assertNull($plan->unavailableReason);
        self::assertEqualsWithDelta([540_000.0, 900.0], [$plan->minerals->deliveredCost->amount()->amount, $plan->minerals->volume], self::DELTA);
        $mix = $plan->oreMix;
        self::assertNotNull($mix);
        self::assertEqualsWithDelta([454_500.0, 45.0], [$mix->deliveredCost->amount()->amount, $mix->volume], self::DELTA);
        self::assertEqualsWithDelta([[self::COMPRESSED_VELDSPAR, 3, 300, 45.0, 454_500.0, SourcingSide::Jita]], $this->oreLinesOf($mix->ores), self::DELTA);
        self::assertSame([], $mix->direct);
        self::assertSame([], $mix->surplus);
        self::assertEqualsWithDelta([0.0, 454_500.0], [$mix->surplusValue->amount, $mix->indicativeNetCost->amount], self::DELTA);
        self::assertNull($mix->refineryTax);
        self::assertTrue($mix->excludesRefineryTax);
        self::assertSame([0, []], [$plan->unpricedOreCount, $plan->unknownFamilySkillTypeIds]);
    }

    public function testExampleE3TwoMineralsSharingAnOreAreCoveredByItAndTheSurplusIsValuedAtTheJitaBuyPrice(): void
    {
        $plan = $this->plan(
            [$this->minerals(self::TRITANIUM, 25_000), $this->minerals(self::PYERITE, 12_000)],
            ores: [$this->scordite()],
            yields: [self::SIMPLE_ORE_PROCESSING => 0.5],
            jitaPrices: [self::TRITANIUM => 5.0, self::PYERITE => 12.0, self::COMPRESSED_SCORDITE => 1_000.0],
            volumes: [self::TRITANIUM => 0.01, self::PYERITE => 0.02, self::COMPRESSED_SCORDITE => 0.1],
            buyPrices: [self::TRITANIUM => 4.0, self::PYERITE => 9.0],
        );

        self::assertEqualsWithDelta([318_000.0, 490.0], [$plan->minerals->deliveredCost->amount()->amount, $plan->minerals->volume], self::DELTA);
        $mix = $plan->oreMix;
        self::assertNotNull($mix);
        self::assertEqualsWithDelta([303_000.0, 30.0], [$mix->deliveredCost->amount()->amount, $mix->volume], self::DELTA);
        self::assertEqualsWithDelta([[self::COMPRESSED_SCORDITE, 3, 300, 30.0, 303_000.0, SourcingSide::Jita]], $this->oreLinesOf($mix->ores), self::DELTA);
        self::assertSame([], $mix->direct);
        self::assertEqualsWithDelta([self::TRITANIUM => [5_000, 20_000.0], self::PYERITE => [3_000, 27_000.0]], $this->surplusOf($mix->surplus), self::DELTA);
        self::assertEqualsWithDelta([47_000.0, 256_000.0], [$mix->surplusValue->amount, $mix->indicativeNetCost->amount], self::DELTA);
        self::assertTrue($mix->excludesRefineryTax);
    }

    public function testASurplusWithoutJitaBuyPriceHasAnUnknownValueAndMakesTheIndicativeNetCostUnknown(): void
    {
        $plan = $this->plan(
            [$this->minerals(self::TRITANIUM, 25_000), $this->minerals(self::PYERITE, 12_000)],
            ores: [$this->scordite()],
            yields: [self::SIMPLE_ORE_PROCESSING => 0.5],
            jitaPrices: [self::TRITANIUM => 5.0, self::PYERITE => 12.0, self::COMPRESSED_SCORDITE => 1_000.0],
            volumes: [self::TRITANIUM => 0.01, self::PYERITE => 0.02, self::COMPRESSED_SCORDITE => 0.1],
            buyPrices: [self::TRITANIUM => 4.0],
        );

        $mix = $plan->oreMix;
        self::assertNotNull($mix);
        self::assertEqualsWithDelta(303_000.0, $mix->deliveredCost->amount()->amount, self::DELTA);
        self::assertEqualsWithDelta([self::TRITANIUM => [5_000, 20_000.0], self::PYERITE => [3_000, null]], $this->surplusOf($mix->surplus), self::DELTA);
        self::assertNull($mix->surplusValue);
        self::assertNull($mix->indicativeNetCost);
    }

    public function testAMineralWithoutUsableOreIsBoughtDirectlyNextToTheOreOfTheOthers(): void
    {
        $plan = $this->plan(
            [$this->minerals(self::TRITANIUM, 90_000), $this->minerals(self::MEGACYTE, 2_000)],
            jitaPrices: [self::TRITANIUM => 5.0, self::MEGACYTE => 800.0, self::COMPRESSED_VELDSPAR => 1_500.0],
            volumes: [self::TRITANIUM => 0.01, self::MEGACYTE => 0.01, self::COMPRESSED_VELDSPAR => 0.15],
        );

        self::assertEqualsWithDelta([2_142_000.0, 920.0], [$plan->minerals->deliveredCost->amount()->amount, $plan->minerals->volume], self::DELTA);
        $mix = $plan->oreMix;
        self::assertNotNull($mix);
        self::assertEqualsWithDelta([2_056_500.0, 65.0], [$mix->deliveredCost->amount()->amount, $mix->volume], self::DELTA);
        self::assertEqualsWithDelta([[self::COMPRESSED_VELDSPAR, 3, 300, 45.0, 454_500.0, SourcingSide::Jita]], $this->oreLinesOf($mix->ores), self::DELTA);
        self::assertEqualsWithDelta([[self::MEGACYTE, 2_000, 1_602_000.0, SourcingSide::Jita]], $this->directLinesOf($mix->direct), self::DELTA);
        self::assertSame([], $mix->surplus);
    }

    public function testAMineralNeitherCoverableByAnOreNorPricedDirectlyMakesTheOreMixUnavailable(): void
    {
        $plan = $this->plan(
            [$this->minerals(self::TRITANIUM, 90_000), $this->minerals(self::MEGACYTE, 2_000)],
            jitaPrices: [self::TRITANIUM => 5.0, self::COMPRESSED_VELDSPAR => 1_500.0],
        );

        self::assertSame(OreMixUnavailableReason::UncoveredMineral, $plan->unavailableReason);
        self::assertNull($plan->oreMix);
        self::assertFalse($plan->minerals->deliveredCost->isKnown());
        self::assertContainsEquals(MissingData::marketPrice(self::MEGACYTE), $plan->minerals->deliveredCost->missingData);
    }

    public function testExampleE5AnOreWithoutPriceIsDiscardedAndCounted(): void
    {
        $plan = $this->plan(
            [$this->minerals(self::TRITANIUM, 90_000)],
            ores: [$this->veldspar(), $this->pyroxeres(self::SIMPLE_ORE_PROCESSING)],
        );

        $mix = $plan->oreMix;
        self::assertNotNull($mix);
        self::assertSame(1, $plan->unpricedOreCount);
        self::assertSame([self::COMPRESSED_VELDSPAR], array_map(static fn (OreMixOreLine $line): int => $line->typeId, $mix->ores));
        self::assertEqualsWithDelta(454_500.0, $mix->deliveredCost->amount()->amount, self::DELTA);
    }

    public function testWhenEveryCandidateOreIsWithoutPriceThereIsNoUsableOre(): void
    {
        $plan = $this->plan(
            [$this->minerals(self::TRITANIUM, 90_000)],
            jitaPrices: [self::TRITANIUM => 5.0],
        );

        self::assertSame(OreMixUnavailableReason::NoUsableOre, $plan->unavailableReason);
        self::assertNull($plan->oreMix);
        self::assertSame(1, $plan->unpricedOreCount);
    }

    public function testARefineryTaxIsAddedToTheCostOfTheLotsAndNoLongerExcludedFromTheOreMix(): void
    {
        $plan = $this->plan(
            [$this->minerals(self::TRITANIUM, 90_000)],
            adjustedPrices: [self::TRITANIUM => 6.0],
            refineryTaxPercent: 5.0,
        );

        $mix = $plan->oreMix;
        self::assertNotNull($mix);
        self::assertEqualsWithDelta([481_500.0, 27_000.0], [$mix->deliveredCost->amount()->amount, $mix->refineryTax->amount], self::DELTA);
        self::assertFalse($mix->excludesRefineryTax);
        self::assertEqualsWithDelta(481_500.0, $mix->indicativeNetCost->amount, self::DELTA);
    }

    public function testARefineryTaxWithoutAdjustedPriceOfTheObtainedMineralMakesTheOreMixCostUnknown(): void
    {
        $plan = $this->plan(
            [$this->minerals(self::TRITANIUM, 90_000)],
            refineryTaxPercent: 5.0,
        );

        self::assertNull($plan->unavailableReason);
        $mix = $plan->oreMix;
        self::assertNotNull($mix);
        self::assertFalse($mix->deliveredCost->isKnown());
        self::assertContainsEquals(MissingData::adjustedPrice(self::TRITANIUM), $mix->deliveredCost->missingData);
        self::assertNull($mix->indicativeNetCost);
    }

    public function testAnOreOfAFamilyWithUnknownLevelIsExcludedEvenWhenCheaperAndTheFamilyIsReported(): void
    {
        $plan = $this->plan(
            [$this->minerals(self::TRITANIUM, 90_000)],
            ores: [$this->veldspar(), $this->pyroxeres(self::COHERENT_ORE_PROCESSING)],
            jitaPrices: [self::TRITANIUM => 5.0, self::COMPRESSED_VELDSPAR => 1_500.0, self::COMPRESSED_PYROXERES => 500.0],
            volumes: [self::TRITANIUM => 0.01, self::COMPRESSED_VELDSPAR => 0.15, self::COMPRESSED_PYROXERES => 0.15],
        );

        $mix = $plan->oreMix;
        self::assertNotNull($mix);
        self::assertSame([self::COMPRESSED_VELDSPAR], array_map(static fn (OreMixOreLine $line): int => $line->typeId, $mix->ores));
        self::assertSame([self::COHERENT_ORE_PROCESSING], $plan->unknownFamilySkillTypeIds);
        self::assertSame(0, $plan->unpricedOreCount);
        self::assertEqualsWithDelta(454_500.0, $mix->deliveredCost->amount()->amount, self::DELTA);
    }

    private function plan(
        array $minerals,
        ?array $ores = null,
        ?array $yields = null,
        ?array $jitaPrices = null,
        ?array $volumes = null,
        array $buyPrices = [],
        array $adjustedPrices = [],
        ?float $refineryTaxPercent = null,
    ): OreMixPlan {
        $comparator = new MaterialSourcingComparator(
            new InMemoryMarketPrices($jitaPrices ?? [self::TRITANIUM => 5.0, self::COMPRESSED_VELDSPAR => 1_500.0]),
            new InMemoryStructureMarketPrices(),
            new InMemoryItemVolumes($volumes ?? [self::TRITANIUM => 0.01, self::COMPRESSED_VELDSPAR => 0.15]),
            new InMemoryJumpDistances(),
        );
        $planner = new OreMixPlanner(
            $comparator,
            new InMemoryReprocessableOres($ores ?? [$this->veldspar()]),
            new InMemoryJitaBuyPrices($buyPrices),
            new InMemoryAdjustedPrices($adjustedPrices),
        );

        return $planner->plan(
            $minerals,
            null,
            new FavoriteSystems(self::WORKSHOP_SYSTEM_ID, null, new CourierHub(self::WORKSHOP_SYSTEM_ID, 100.0, 50.0)),
            null,
            $yields ?? [self::SIMPLE_ORE_PROCESSING => 0.75],
            $refineryTaxPercent,
        );
    }

    private function minerals(int $typeId, int $quantity): MaterialToSource
    {
        return new MaterialToSource($typeId, new Quantity($quantity), ActivityKind::Manufacturing);
    }

    private function veldspar(): ReprocessableOre
    {
        return new ReprocessableOre(self::COMPRESSED_VELDSPAR, 'Compressed Veldspar', 100, self::SIMPLE_ORE_PROCESSING, [self::TRITANIUM => 40_000]);
    }

    private function scordite(): ReprocessableOre
    {
        return new ReprocessableOre(self::COMPRESSED_SCORDITE, 'Compressed Scordite', 100, self::SIMPLE_ORE_PROCESSING, [self::TRITANIUM => 20_000, self::PYERITE => 10_000]);
    }

    private function pyroxeres(int $oreProcessingSkillTypeId): ReprocessableOre
    {
        return new ReprocessableOre(self::COMPRESSED_PYROXERES, 'Compressed Pyroxeres', 100, $oreProcessingSkillTypeId, [self::TRITANIUM => 90_000]);
    }

    private function oreLinesOf(array $lines): array
    {
        return array_map(
            static fn (OreMixOreLine $line): array => [$line->typeId, $line->lots, $line->quantity, $line->volume, self::amountOf($line->deliveredCost), $line->market],
            $lines,
        );
    }

    private function directLinesOf(array $lines): array
    {
        return array_map(
            static fn (OreMixDirectLine $line): array => [$line->typeId, $line->quantity, self::amountOf($line->deliveredCost), $line->market],
            $lines,
        );
    }

    private function surplusOf(array $lines): array
    {
        $byTypeId = [];
        foreach ($lines as $line) {
            \assert($line instanceof OreMixSurplusLine);
            $byTypeId[$line->typeId] = [$line->quantity, $line->jitaBuyValue?->amount];
        }
        ksort($byTypeId);

        return $byTypeId;
    }

    private static function amountOf(Cost $cost): ?float
    {
        return $cost->isKnown() ? $cost->amount()->amount : null;
    }
}
