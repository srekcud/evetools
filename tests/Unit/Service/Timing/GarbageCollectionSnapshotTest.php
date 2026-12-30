<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Timing;

use App\Service\Timing\GarbageCollectionSnapshot;
use App\Service\Timing\RequestTiming;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(GarbageCollectionSnapshot::class)]
#[Group('issue-2077')]
final class GarbageCollectionSnapshotTest extends TestCase
{
    private const int CYCLES_TO_COLLECT = 1_000;
    private const string TWO_RUNS_OR_MORE = '/gc;dur=\d+\.\d;desc="([2-9]|\d{2,}) runs"/';
    private const string NO_RUN = '/gc;dur=\d+\.\d;desc="0 runs"/';

    public function testItCountsTheCollectionsRunAfterItWasTaken(): void
    {
        $snapshot = GarbageCollectionSnapshot::now();
        $this->collectCycles();
        $this->collectCycles();
        $timing = new RequestTiming();

        $snapshot->recordSinceInto($timing);

        self::assertMatchesRegularExpression(self::TWO_RUNS_OR_MORE, $timing->headerValue(1.0));
    }

    public function testItIgnoresTheCollectionsRunBeforeItWasTaken(): void
    {
        $this->collectCycles();
        $snapshot = GarbageCollectionSnapshot::now();
        $timing = new RequestTiming();

        $snapshot->recordSinceInto($timing);

        self::assertMatchesRegularExpression(self::NO_RUN, $timing->headerValue(1.0));
    }

    public function testItRecordsTheElapsedCollectorTimeInMillisecondsAndTheRunsBetweenTheTwoReadings(): void
    {
        $readings = [
            ['runs' => 3, 'collector_time' => 0.5],
            ['runs' => 5, 'collector_time' => 0.75],
        ];
        $readStatus = static function () use (&$readings): array {
            return array_shift($readings);
        };
        $snapshot = GarbageCollectionSnapshot::now($readStatus);
        $timing = new RequestTiming();

        $snapshot->recordSinceInto($timing);

        self::assertStringContainsString('gc;dur=250.0;desc="2 runs"', $timing->headerValue(1000.0));
    }

    private function collectCycles(): void
    {
        for ($cycle = 0; $cycle < self::CYCLES_TO_COLLECT; ++$cycle) {
            $first = new \stdClass();
            $second = new \stdClass();
            $first->other = $second;
            $second->other = $first;
        }
        gc_collect_cycles();
    }
}
