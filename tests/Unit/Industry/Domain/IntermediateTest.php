<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Intermediate;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(Intermediate::class)]
#[Group('issue-1709')]
final class IntermediateTest extends TestCase
{
    private const int FERNITE_CARBIDE = 16_673;

    public function testTotalRunsAreTheSumOfTheRunsOfItsJobs(): void
    {
        $intermediate = $this->intermediateProducing(37, [$this->jobOf(3), $this->jobOf(5)]);

        $this->assertSame(8, $intermediate->totalRuns());
    }

    public function testUnitsPerRunAreTheQuantityProducedOverTheTotalRunsOfItsJobs(): void
    {
        $intermediate = $this->intermediateProducing(40, [$this->jobOf(3), $this->jobOf(5)]);

        $this->assertSame(5, $intermediate->unitsPerRun());
    }

    public function testUnitsPerRunAreRoundedDownWhenTheQuantityProducedIsNotAMultipleOfTheTotalRuns(): void
    {
        $intermediate = $this->intermediateProducing(37, [$this->jobOf(3), $this->jobOf(5)]);

        $this->assertSame(4, $intermediate->unitsPerRun());
    }

    public function testUnitsPerRunAreZeroWhenTheStockCoversTheWholeDemandAndNoJobIsNeeded(): void
    {
        $intermediate = new Intermediate(new Quantity(12), new Quantity(12), new Quantity(0), new Quantity(0), []);

        $this->assertSame(0, $intermediate->totalRuns());
        $this->assertSame(0, $intermediate->unitsPerRun());
    }

    private function jobOf(int $runs): Job
    {
        return new Job(self::FERNITE_CARBIDE, ActivityKind::Reaction, new Runs($runs), new MaterialEfficiency(0), new TimeEfficiency(0), []);
    }

    private function intermediateProducing(int $quantityProduced, array $jobs): Intermediate
    {
        return new Intermediate(new Quantity($quantityProduced), new Quantity(0), new Quantity($quantityProduced), new Quantity(0), $jobs);
    }
}
