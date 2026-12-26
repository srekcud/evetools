<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\JobSplit;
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

        self::assertSame([['characterName' => null, 'runs' => 347, 'count' => 1], ['characterName' => null, 'runs' => 346, 'count' => 1]], $groups);
    }

    public function testRunsUnderTheCapStayOneJobWhenNoSlotIsFree(): void
    {
        self::assertSame([['characterName' => null, 'runs' => 100, 'count' => 1]], JobSplit::of(new Runs(100), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 0]));
    }

    public function testRunsAreSpreadEvenlyOverTheFreeSlotsOfOneCharacter(): void
    {
        $groups = JobSplit::of(new Runs(693), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 6]);

        self::assertSame([['characterName' => 'Alpha', 'runs' => 116, 'count' => 3], ['characterName' => 'Alpha', 'runs' => 115, 'count' => 3]], $groups);
    }

    public function testJobsGoFirstToTheCharacterWithTheMostFreeSlots(): void
    {
        $groups = JobSplit::of(new Runs(693), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 2, 'Bravo' => 4]);

        self::assertSame(
            [
                ['characterName' => 'Bravo', 'runs' => 116, 'count' => 3],
                ['characterName' => 'Bravo', 'runs' => 115, 'count' => 1],
                ['characterName' => 'Alpha', 'runs' => 115, 'count' => 2],
            ],
            $groups,
        );
    }

    public function testJobsBeyondTheFreeSlotsAreLeftWithoutCharacter(): void
    {
        $groups = JobSplit::of(new Runs(1200), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 2]);

        self::assertSame([['characterName' => 'Alpha', 'runs' => 400, 'count' => 2], ['characterName' => null, 'runs' => 400, 'count' => 1]], $groups);
    }

    public function testNeverMoreJobsThanRuns(): void
    {
        self::assertSame([['characterName' => 'Alpha', 'runs' => 1, 'count' => 3]], JobSplit::of(new Runs(3), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 10]));
    }

    public function testSingleFreeSlotTakesTheWholeLineUnderTheCap(): void
    {
        self::assertSame([['characterName' => 'Alpha', 'runs' => 100, 'count' => 1]], JobSplit::of(new Runs(100), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 1]));
    }

    public function testCharactersWithTheSameFreeSlotsAreOrderedByName(): void
    {
        $groups = JobSplit::of(new Runs(10), new Runs(self::FORMULA_MAX_RUNS), ['Bravo' => 1, 'Alpha' => 1]);

        self::assertSame([['characterName' => 'Alpha', 'runs' => 5, 'count' => 1], ['characterName' => 'Bravo', 'runs' => 5, 'count' => 1]], $groups);
    }

    public function testCharactersWithoutPositiveFreeSlotsAreIgnored(): void
    {
        $groups = JobSplit::of(new Runs(10), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => -2, 'Bravo' => 3, 'Charlie' => 0]);

        self::assertSame([['characterName' => 'Bravo', 'runs' => 4, 'count' => 1], ['characterName' => 'Bravo', 'runs' => 3, 'count' => 2]], $groups);
    }

    public function testJobSizeIsRoundedUpWhenRunsDoNotDivideEvenlyBetweenJobs(): void
    {
        $groups = JobSplit::of(new Runs(7), new Runs(self::FORMULA_MAX_RUNS), ['Alpha' => 3]);

        self::assertSame([['characterName' => 'Alpha', 'runs' => 3, 'count' => 1], ['characterName' => 'Alpha', 'runs' => 2, 'count' => 2]], $groups);
    }

    public function testThreeCharactersWithTheSameFreeSlotsAreOrderedByName(): void
    {
        $groups = JobSplit::of(new Runs(3), new Runs(self::FORMULA_MAX_RUNS), ['Charlie' => 1, 'Bravo' => 1, 'Alpha' => 1]);

        self::assertSame(
            [['characterName' => 'Alpha', 'runs' => 1, 'count' => 1], ['characterName' => 'Bravo', 'runs' => 1, 'count' => 1], ['characterName' => 'Charlie', 'runs' => 1, 'count' => 1]],
            $groups,
        );
    }
}
