<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\JobSplit;
use App\Industry\Domain\LaunchJobGroup;
use App\Industry\Domain\Runs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(JobSplit::class)]
#[Group('issue-1737')]
final class JobSplitTest extends TestCase
{
    private const int FORMULA_MAX_RUNS = 544;

    public function testWithoutFreeSlotRunsAreSplitUnderTheCapOnly(): void
    {
        $groups = JobSplit::of(new Runs(693), new Runs(self::FORMULA_MAX_RUNS), []);

        self::assertEquals([new LaunchJobGroup(null, 347, 1), new LaunchJobGroup(null, 346, 1)], $groups);
    }

    public function testRunsUnderTheCapStayOneJobWhenNoSlotIsFree(): void
    {
        self::assertEquals([new LaunchJobGroup(null, 100, 1)], JobSplit::of(new Runs(100), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 0]));
    }

    public function testRunsAreSpreadEvenlyOverTheFreeSlotsOfOneCharacter(): void
    {
        $groups = JobSplit::of(new Runs(693), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 6]);

        self::assertEquals([new LaunchJobGroup('Alpha', 116, 3), new LaunchJobGroup('Alpha', 115, 3)], $groups);
    }

    public function testJobsGoFirstToTheCharacterWithTheMostFreeSlots(): void
    {
        $groups = JobSplit::of(new Runs(693), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 2, 'Bravo' => 4]);

        self::assertEquals(
            [
                new LaunchJobGroup('Bravo', 116, 3),
                new LaunchJobGroup('Bravo', 115, 1),
                new LaunchJobGroup('Alpha', 115, 2),
            ],
            $groups,
        );
    }

    public function testJobsBeyondTheFreeSlotsAreLeftWithoutCharacter(): void
    {
        $groups = JobSplit::of(new Runs(1200), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 2]);

        self::assertEquals([new LaunchJobGroup('Alpha', 400, 2), new LaunchJobGroup(null, 400, 1)], $groups);
    }

    public function testNeverMoreJobsThanRuns(): void
    {
        self::assertEquals([new LaunchJobGroup('Alpha', 1, 3)], JobSplit::of(new Runs(3), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 10]));
    }

    public function testSingleFreeSlotTakesTheWholeLineUnderTheCap(): void
    {
        self::assertEquals([new LaunchJobGroup('Alpha', 100, 1)], JobSplit::of(new Runs(100), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 1]));
    }

    public function testCharactersWithTheSameFreeSlotsAreOrderedByName(): void
    {
        $groups = JobSplit::of(new Runs(10), new Runs(self::FORMULA_MAX_RUNS), ['Bravo' => 1, 'Alpha' => 1]);

        self::assertEquals([new LaunchJobGroup('Alpha', 5, 1), new LaunchJobGroup('Bravo', 5, 1)], $groups);
    }

    public function testCharactersWithoutPositiveFreeSlotsAreIgnored(): void
    {
        $groups = JobSplit::of(new Runs(10), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => -2, 'Bravo' => 3, 'Charlie' => 0]);

        self::assertEquals([new LaunchJobGroup('Bravo', 4, 1), new LaunchJobGroup('Bravo', 3, 2)], $groups);
    }

    public function testJobSizeIsRoundedUpWhenRunsDoNotDivideEvenlyBetweenJobs(): void
    {
        $groups = JobSplit::of(new Runs(7), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 3]);

        self::assertEquals([new LaunchJobGroup('Alpha', 3, 1), new LaunchJobGroup('Alpha', 2, 2)], $groups);
    }

    public function testThreeCharactersWithTheSameFreeSlotsAreOrderedByName(): void
    {
        $groups = JobSplit::of(new Runs(3), new Runs(self::FORMULA_MAX_RUNS), ['Charlie' => 1, 'Bravo' => 1, 'Alpha' => 1]);

        self::assertEquals(
            [new LaunchJobGroup('Alpha', 1, 1), new LaunchJobGroup('Bravo', 1, 1), new LaunchJobGroup('Charlie', 1, 1)],
            $groups,
        );
    }

    #[Group('issue-2186')]
    public function testRunsNotSpreadOverTheFreeSlotsStayOneJobForTheBusiestFreeCharacter(): void
    {
        $groups = JobSplit::of(new Runs(196), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 9], spreadsOverFreeSlots: false);

        self::assertEquals([new LaunchJobGroup('Alpha', 196, 1)], $groups);
    }
}
