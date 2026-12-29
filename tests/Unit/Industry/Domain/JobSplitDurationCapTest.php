<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\JobSplit;
use App\Industry\Domain\LaunchJobGroup;
use App\Industry\Domain\Runs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(JobSplit::class)]
#[Group('issue-1905')]
final class JobSplitDurationCapTest extends TestCase
{
    /**
     * @param list<array{characterName: string|null, runs: int, count: int}> $expected
     */
    #[DataProvider('splits')]
    public function testTheDurationCapAddsToTheBlueprintCapAndTheFreeSlots(int $remaining, int $blueprintCap, int $durationCap, int $freeSlots, array $expected): void
    {
        $groups = JobSplit::of(new Runs($remaining), new Runs($blueprintCap), ['Alpha' => $freeSlots], new Runs($durationCap));

        self::assertSame($expected, array_map(static fn (LaunchJobGroup $group): array => $group->toArray(), $groups));
    }

    /**
     * @return iterable<string, array{int, int, int, int, list<array{characterName: string|null, runs: int, count: int}>}>
     */
    public static function splits(): iterable
    {
        yield 'duration cap alone' => [100, 200, 48, 1, [
            ['characterName' => 'Alpha', 'runs' => 34, 'count' => 1],
            ['characterName' => null, 'runs' => 33, 'count' => 2],
        ]];
        yield 'duration cap above the runs' => [100, 200, 240, 1, [['characterName' => 'Alpha', 'runs' => 100, 'count' => 1]]];
        yield 'blueprint cap below the duration cap' => [100, 40, 48, 1, [
            ['characterName' => 'Alpha', 'runs' => 34, 'count' => 1],
            ['characterName' => null, 'runs' => 33, 'count' => 2],
        ]];
        yield 'free slots ask for more jobs' => [100, 200, 48, 5, [['characterName' => 'Alpha', 'runs' => 20, 'count' => 5]]];
        yield 'one run longer than the duration' => [1, 200, 1, 1, [['characterName' => 'Alpha', 'runs' => 1, 'count' => 1]]];
    }
}
