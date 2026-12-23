<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\PlannedProduction;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StructureRig;
use App\Industry\Application\StructureTotalCostComparator;
use App\Industry\Application\StructureType;
use App\Industry\Application\WorkStationAdvisor;
use App\Industry\Application\WorkStationRow;
use App\Industry\Application\WorkTypeAdvice;
use App\Industry\Application\WorkTypeClassifier;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\RigBonus;
use App\Industry\Domain\RigSecurityModifiers;
use App\Industry\Domain\SecurityClass;
use App\Tests\Unit\Industry\Application\Double\InMemoryAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryItemVolumes;
use App\Tests\Unit\Industry\Application\Double\InMemoryMarketPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemoryShipProducts;
use App\Tests\Unit\Industry\Application\Double\RecordingAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\RecordingMarketPrices;
use App\Tests\Unit\Industry\Application\Double\StructureTotalCostExample as Example;
use App\Tests\Unit\Industry\Application\Double\WorkStationAdvisorScenario as Scenario;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(WorkStationAdvisor::class)]
#[Group('issue-1569')]
final class WorkStationAdvisorCostMemoryTest extends TestCase
{
    private const int PRODUCT_TYPE_ID = Example::PRODUCT_TYPE_ID;
    private const int MORPHITE = 11399;
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const array UNIT_PRICES = [self::MORPHITE => 100.0, self::TRITANIUM => 5.0, self::PYERITE => 9.0];
    private const array BASE_QUANTITIES_PER_RUN = [self::MORPHITE => 100, self::TRITANIUM => 1000, self::PYERITE => 500];

    private RecordingMarketPrices $marketPrices;
    private RecordingAdjustedPrices $adjustedPrices;

    public function testTwoJobsOfTheSameRunsOverFourStructuresOfTwoMultipliersValueTheMaterialsTwice(): void
    {
        $advice = $this->adviseTwoJobs($this->advisor(), $this->fourStructures());

        self::assertSame(
            ['A' => [390_000.0, 35_100.0], 'B' => [390_000.0, 35_100.0], 'C' => [351_000.0, 33_150.0], 'D' => [390_000.0, 35_100.0]],
            $this->costsByStructure($advice),
        );
        self::assertCount(2, $this->marketPrices->requests);
    }

    public function testTheEstimatedItemValueOfAProductAndRunsIsReadOncePerMaterialOfTheRecipe(): void
    {
        $this->adviseTwoJobs($this->advisor(), $this->fourStructures());

        self::assertSame([self::MORPHITE, self::TRITANIUM, self::PYERITE], $this->adjustedPrices->requests);
    }

    public function testSameRiggedStructureInTwoSecuritiesIsValuedSeparately(): void
    {
        $structures = [
            Example::riggedStructure('H', Example::WORKSHOP_SYSTEM_ID),
            Example::riggedStructure('I', Example::THREE_JUMPS_SYSTEM_ID),
            $this->riggedLowSecStructure('L'),
        ];

        $advice = $this->adviseTwoJobs($this->advisor(), $structures);

        self::assertSame(
            ['H' => [351_000.0, 33_150.0], 'I' => [351_000.0, 33_150.0], 'L' => [315_900.0, 33_150.0]],
            $this->costsByStructure($advice),
        );
        self::assertCount(2, $this->marketPrices->requests);
    }

    public function testTheMemoryIsNotKeptFromOneAdviceToTheNext(): void
    {
        $advisor = $this->advisor();

        $first = $this->adviseTwoJobs($advisor, $this->fourStructures());
        $second = $this->adviseTwoJobs($advisor, $this->fourStructures());

        self::assertEquals($first, $second);
        self::assertCount(4, $this->marketPrices->requests);
        self::assertCount(6, $this->adjustedPrices->requests);
    }

    private function advisor(): WorkStationAdvisor
    {
        $this->marketPrices = new RecordingMarketPrices(new InMemoryMarketPrices(self::UNIT_PRICES));
        $this->adjustedPrices = new RecordingAdjustedPrices(new InMemoryAdjustedPrices(self::UNIT_PRICES));
        $volumes = new InMemoryItemVolumes([self::PRODUCT_TYPE_ID => 100.0, self::MORPHITE => 0.01, self::TRITANIUM => 0.01, self::PYERITE => 0.01]);

        return new WorkStationAdvisor(
            new InMemoryBlueprintCatalog(Scenario::recipe(self::PRODUCT_TYPE_ID, ActivityKind::Manufacturing, 1, self::BASE_QUANTITIES_PER_RUN)),
            new InMemoryRigCategories([self::PRODUCT_TYPE_ID => Example::PRODUCT_CATEGORY]),
            new StructureTotalCostComparator($this->marketPrices, $this->adjustedPrices, Example::costIndices(), Example::jumpDistances(), $volumes),
            Example::costIndices(),
            $volumes,
            new WorkTypeClassifier(new InMemoryShipProducts([])),
            Example::jumpDistances(),
        );
    }

    private function adviseTwoJobs(WorkStationAdvisor $advisor, array $structures): WorkTypeAdvice
    {
        $job = Scenario::job(self::PRODUCT_TYPE_ID, ActivityKind::Manufacturing, 10, [self::MORPHITE => 1000, self::TRITANIUM => 10_000, self::PYERITE => 5000]);
        $plan = Scenario::plan([$job, $job], [self::MORPHITE => 2000, self::TRITANIUM => 20_000, self::PYERITE => 10_000]);

        $advices = $advisor->advise(new PlannedProduction($plan, []), $structures, Scenario::favoriteSystemsWithHub(), [self::PRODUCT_TYPE_ID]);

        self::assertCount(1, $advices);

        return $advices[0];
    }

    private function costsByStructure(WorkTypeAdvice $advice): array
    {
        $costs = [];
        foreach ($advice->rows as $row) {
            self::assertInstanceOf(WorkStationRow::class, $row);
            $costs[$row->structure->id] = [round($row->materialsCost, 2), round($row->installationCost, 2)];
        }
        ksort($costs);

        return $costs;
    }

    private function fourStructures(): array
    {
        return [
            Example::unriggedStructure('A', Example::WORKSHOP_SYSTEM_ID, Example::WORKSHOP_FACILITY_TAX_RATE),
            Example::unriggedStructure('B', Example::THREE_JUMPS_SYSTEM_ID, Example::WORKSHOP_FACILITY_TAX_RATE),
            Example::riggedStructure('C', Example::SECOND_THREE_JUMPS_SYSTEM_ID),
            Example::unriggedStructure('D', Example::EIGHT_JUMPS_SYSTEM_ID, Example::WORKSHOP_FACILITY_TAX_RATE),
        ];
    }

    private function riggedLowSecStructure(string $id): ProductionStructure
    {
        return new ProductionStructure(
            $id,
            StructureType::EngineeringComplex,
            SecurityClass::LowSec,
            Example::WORKSHOP_SYSTEM_ID,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            Multiplier::one(),
            [new StructureRig(new RigBonus(Example::RIG_REDUCTION_PERCENT, new RigSecurityModifiers(1.0, 1.9, 2.1)), [Example::PRODUCT_CATEGORY])],
            Multiplier::one(),
            Example::RIGGED_FACILITY_TAX_RATE,
        );
    }
}
