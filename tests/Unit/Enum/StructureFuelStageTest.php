<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\StructureFuelStage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StructureFuelStage::class)]
#[Group('issue-2210')]
final class StructureFuelStageTest extends TestCase
{
    #[DataProvider('fuelDaysAndTheirStage')]
    public function testTheStageIsTheSmallestThresholdCrossedByTheExactFuelDays(?float $fuelDays, ?StructureFuelStage $expectedStage): void
    {
        self::assertSame($expectedStage, StructureFuelStage::fromFuelDays($fuelDays));
    }

    public static function fuelDaysAndTheirStage(): iterable
    {
        yield '8 days is above every threshold' => [8.0, null];
        yield 'exactly 7 days crosses no threshold' => [7.0, null];
        yield '6 days crosses the week' => [6.0, StructureFuelStage::Week];
        yield 'exactly 3 days is still the week' => [3.0, StructureFuelStage::Week];
        yield '2 days crosses the three days' => [2.0, StructureFuelStage::ThreeDays];
        yield 'exactly 1 day is still the three days' => [1.0, StructureFuelStage::ThreeDays];
        yield '0.3 days crosses the day' => [0.3, StructureFuelStage::Day];
        yield 'exactly 0 days is empty' => [0.0, StructureFuelStage::Empty];
        yield 'a fuel expiry in the past is empty' => [-0.5, StructureFuelStage::Empty];
        yield 'unknown fuel has no stage' => [null, null];
    }

    public function testTheStageValuesAreTheStoredAndExposedStrings(): void
    {
        self::assertSame(
            ['week', 'three_days', 'day', 'empty'],
            array_map(static fn (StructureFuelStage $stage): string => $stage->value, StructureFuelStage::cases()),
        );
    }
}
