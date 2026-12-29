<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\BlueprintCopyPacking;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('issue-1933')]
final class BlueprintCopyPackingTest extends TestCase
{
    private const int BLUEPRINT_COPY_MAX_RUNS = 10;

    public function testTwoJobsOfFiveRunsFillTheSecondCopyAndTheLargestJobKeepsTheFirstCopyAlone(): void
    {
        $copies = (new BlueprintCopyPacking())->pack([10, 5, 5], self::BLUEPRINT_COPY_MAX_RUNS);

        self::assertSame([
            ['runs' => 10, 'firstIndex' => 0],
            ['runs' => 10, 'firstIndex' => 1],
        ], $copies);
    }

    public function testThreeJobsOfFourRunsShareTheFirstCopyAndTheThirdOpensASecondOne(): void
    {
        $copies = (new BlueprintCopyPacking())->pack([4, 4, 4], self::BLUEPRINT_COPY_MAX_RUNS);

        self::assertSame([
            ['runs' => 8, 'firstIndex' => 0],
            ['runs' => 4, 'firstIndex' => 2],
        ], $copies);
    }

    public function testNoJobLineGivesNoCopy(): void
    {
        self::assertSame([], (new BlueprintCopyPacking())->pack([], self::BLUEPRINT_COPY_MAX_RUNS));
    }

    public function testJobsOfTheSameRunsKeepTheirInputOrderForTheFirstIndexOfEachCopy(): void
    {
        $copies = (new BlueprintCopyPacking())->pack([3, 7, 7, 3], 10);

        self::assertSame([
            ['runs' => 10, 'firstIndex' => 1],
            ['runs' => 10, 'firstIndex' => 2],
        ], $copies);
    }

    public function testEqualRunsAboveHalfTheMaximumEachOpenTheirOwnCopyInInputOrder(): void
    {
        $copies = (new BlueprintCopyPacking())->pack([6, 6, 6], 10);

        self::assertSame([
            ['runs' => 6, 'firstIndex' => 0],
            ['runs' => 6, 'firstIndex' => 1],
            ['runs' => 6, 'firstIndex' => 2],
        ], $copies);
    }

    public function testJobFittingSeveralCopiesJoinsTheFirstOne(): void
    {
        $copies = (new BlueprintCopyPacking())->pack([6, 6, 4], 10);

        self::assertSame([
            ['runs' => 10, 'firstIndex' => 0],
            ['runs' => 6, 'firstIndex' => 1],
        ], $copies);
    }
}
