<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\PlannedProduction;
use App\Industry\Application\WorkStationAdvisor;
use App\Industry\Application\WorkStationRow;
use App\Industry\Application\WorkType;
use App\Industry\Application\WorkTypeAdvice;
use App\Industry\Domain\ActivityKind;
use App\Tests\Unit\Industry\Application\Double\StructureTotalCostExample as Example;
use App\Tests\Unit\Industry\Application\Double\WorkStationAdvisorScenario as Scenario;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WorkStationAdvisor::class)]
final class WorkStationAdvisorIntermediateMaterialsTest extends TestCase
{
    private const int ISHTAR = 12005;
    private const int TRITANIUM = 34;
    private const int COMPOSITE = 16670;
    private const int SIMPLE_REACTION_PRODUCT = 16634;
    private const int MOON_GOO_A = 16633;
    private const int MOON_GOO_B = 16635;

    private const float TRITANIUM_PRICE = 5.0;
    private const float COMPOSITE_PRICE = 400.0;
    private const float SIMPLE_REACTION_PRODUCT_PRICE = 50.0;
    private const float MOON_GOO_A_PRICE = 2.0;
    private const float MOON_GOO_B_PRICE = 3.0;

    public function testReactionCardMaterialsAreTheLeavesNotTheIntermediateProducedByAnotherReactionJob(): void
    {
        $advices = $this->advise();

        $this->assertSame(100 * self::MOON_GOO_A_PRICE + 20 * self::MOON_GOO_B_PRICE, $this->materialsOf($advices, WorkType::Reaction));
    }

    public function testFinalProductsCardMaterialsExcludeTheCompositeProducedByTheReactionCard(): void
    {
        $advices = $this->advise();

        $this->assertSame(10 * self::TRITANIUM_PRICE, $this->materialsOf($advices, WorkType::FinalProducts));
    }

    public function testMaterialsOfAllCardsTogetherCountEveryLeafOnce(): void
    {
        $advices = $this->advise();

        $total = array_sum(array_map(fn (WorkTypeAdvice $advice): float => $this->materialsOf([$advice], $advice->workType), $advices));
        $this->assertSame(
            100 * self::MOON_GOO_A_PRICE + 20 * self::MOON_GOO_B_PRICE + 10 * self::TRITANIUM_PRICE,
            $total,
        );
    }

    public function testMaterialProducedByNoJobOfThePlanIsStillPricedOnTheCard(): void
    {
        $advisor = Scenario::advisor(
            [Scenario::recipe(self::ISHTAR, ActivityKind::Manufacturing, 1, [self::TRITANIUM => 10, self::COMPOSITE => 5])],
            [self::TRITANIUM => 0.1, self::COMPOSITE => 0.1, self::ISHTAR => 1.0],
            [self::TRITANIUM => self::TRITANIUM_PRICE, self::COMPOSITE => self::COMPOSITE_PRICE],
        );
        $plan = Scenario::plan(
            [Scenario::job(self::ISHTAR, ActivityKind::Manufacturing, 1, [self::TRITANIUM => 10, self::COMPOSITE => 5])],
            [self::TRITANIUM => 10, self::COMPOSITE => 5],
        );

        $advices = $advisor->advise(new PlannedProduction($plan, []), [Scenario::complex('CW', Example::WORKSHOP_SYSTEM_ID)], Scenario::favoriteSystemsWithHub(), [self::ISHTAR]);

        $this->assertSame(10 * self::TRITANIUM_PRICE + 5 * self::COMPOSITE_PRICE, $this->materialsOf($advices, WorkType::FinalProducts));
    }

    /**
     * @return list<WorkTypeAdvice>
     */
    private function advise(): array
    {
        $advisor = Scenario::advisor(
            [
                Scenario::recipe(self::ISHTAR, ActivityKind::Manufacturing, 1, [self::TRITANIUM => 10, self::COMPOSITE => 5]),
                Scenario::recipe(self::COMPOSITE, ActivityKind::Reaction, 1, [self::SIMPLE_REACTION_PRODUCT => 10, self::MOON_GOO_B => 20]),
                Scenario::recipe(self::SIMPLE_REACTION_PRODUCT, ActivityKind::Reaction, 1, [self::MOON_GOO_A => 100]),
            ],
            [
                self::TRITANIUM => 0.1,
                self::COMPOSITE => 0.1,
                self::SIMPLE_REACTION_PRODUCT => 0.1,
                self::MOON_GOO_A => 0.1,
                self::MOON_GOO_B => 0.1,
                self::ISHTAR => 1.0,
            ],
            [
                self::TRITANIUM => self::TRITANIUM_PRICE,
                self::COMPOSITE => self::COMPOSITE_PRICE,
                self::SIMPLE_REACTION_PRODUCT => self::SIMPLE_REACTION_PRODUCT_PRICE,
                self::MOON_GOO_A => self::MOON_GOO_A_PRICE,
                self::MOON_GOO_B => self::MOON_GOO_B_PRICE,
            ],
        );
        $plan = Scenario::plan(
            [
                Scenario::job(self::ISHTAR, ActivityKind::Manufacturing, 1, [self::TRITANIUM => 10, self::COMPOSITE => 5]),
                Scenario::job(self::COMPOSITE, ActivityKind::Reaction, 1, [self::SIMPLE_REACTION_PRODUCT => 10, self::MOON_GOO_B => 20]),
                Scenario::job(self::SIMPLE_REACTION_PRODUCT, ActivityKind::Reaction, 1, [self::MOON_GOO_A => 100]),
            ],
            [self::TRITANIUM => 10, self::MOON_GOO_B => 20, self::MOON_GOO_A => 100],
        );

        return $advisor->advise(
            new PlannedProduction($plan, []),
            [Scenario::complex('CW', Example::WORKSHOP_SYSTEM_ID), Scenario::refinery('RB', Example::WORKSHOP_SYSTEM_ID)],
            Scenario::favoriteSystemsWithHub(),
            [self::ISHTAR],
        );
    }

    /**
     * @param list<WorkTypeAdvice> $advices
     */
    private function materialsOf(array $advices, WorkType $type): float
    {
        $advice = array_find($advices, static fn (WorkTypeAdvice $candidate): bool => $candidate->workType === $type);
        $this->assertNotNull($advice);
        $row = $advice->rows[0];
        $this->assertInstanceOf(WorkStationRow::class, $row);
        $this->assertNotNull($row->materialsCost);

        return $row->materialsCost;
    }
}
