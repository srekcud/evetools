<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Market;

use App\Service\Market\AverageDailyVolume;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AverageDailyVolume::class)]
final class AverageDailyVolumeTest extends TestCase
{
    private AverageDailyVolume $averageDailyVolume;

    protected function setUp(): void
    {
        $this->averageDailyVolume = new AverageDailyVolume();
    }

    public function testAverageOfAnEmptyHistoryIsZero(): void
    {
        $this->assertSame(0.0, $this->averageDailyVolume->averageDailyVolume([]));
    }

    public function testAverageOfASingleDayIsItsVolumeAsAFloat(): void
    {
        $this->assertSame(100.0, $this->averageDailyVolume->averageDailyVolume($this->history([100])));
    }

    public function testAverageOfTwoDaysIsTheirMean(): void
    {
        $this->assertSame(100.0, $this->averageDailyVolume->averageDailyVolume($this->history([90, 110])));
    }

    public function testAverageIsRoundedToTwoDecimals(): void
    {
        $this->assertSame(100.67, $this->averageDailyVolume->averageDailyVolume($this->history([100, 101, 101])));
        $this->assertSame(0.33, $this->averageDailyVolume->averageDailyVolume($this->history([1, 0, 0])));
        $this->assertSame(0.67, $this->averageDailyVolume->averageDailyVolume($this->history([2, 0, 0])));
    }

    public function testAverageRoundsAHalfCentUp(): void
    {
        $this->assertSame(0.13, $this->averageDailyVolume->averageDailyVolume($this->history([1, 0, 0, 0, 0, 0, 0, 0])));
        $this->assertSame(0.63, $this->averageDailyVolume->averageDailyVolume($this->history([5, 0, 0, 0, 0, 0, 0, 0])));
    }

    public function testAverageOfDaysWithoutVolumeIsZeroAsAFloat(): void
    {
        $this->assertSame(0.0, $this->averageDailyVolume->averageDailyVolume($this->history(array_fill(0, 30, 0))));
    }

    public function testAverageOfAHistoryShorterThanThirtyDaysUsesEveryDay(): void
    {
        $this->assertSame(15.0, $this->averageDailyVolume->averageDailyVolume($this->history(range(1, 29))));
    }

    public function testAverageOfExactlyThirtyDaysUsesEveryDay(): void
    {
        $this->assertSame(15.5, $this->averageDailyVolume->averageDailyVolume($this->history(range(1, 30))));
    }

    public function testAverageOfALongerHistoryKeepsTheLastThirtyDays(): void
    {
        $this->assertSame(15.5, $this->averageDailyVolume->averageDailyVolume($this->history([1000, ...range(1, 30)])));
        $this->assertSame(3.0, $this->averageDailyVolume->averageDailyVolume($this->history([9999, ...array_fill(0, 30, 3)])));
        $this->assertSame(10.0, $this->averageDailyVolume->averageDailyVolume($this->history([...array_fill(0, 30, 0), ...array_fill(0, 30, 10)])));
    }

    public function testAverageWeightsTheLastDayLikeAnyOtherOfTheWindow(): void
    {
        $this->assertSame(10.0, $this->averageDailyVolume->averageDailyVolume($this->history([...array_fill(0, 29, 0), 300])));
    }

    private function history(array $volumes): array
    {
        return array_map(
            static fn (int $volume): array => ['date' => '2026-01-01', 'order_count' => 1, 'volume' => $volume, 'lowest' => 1.0, 'highest' => 2.0, 'average' => 1.5],
            $volumes,
        );
    }
}
