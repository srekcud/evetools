<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain\FleetDoctrine;

use App\Industry\Domain\FleetDoctrine\SkillRequirements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(SkillRequirements::class)]
#[Group('issue-2219')]
final class SkillRequirementsTest extends TestCase
{
    private const int GUNNERY = 3300;
    private const int MINMATAR_FRIGATE = 3330;
    private const int DRONES = 3436;

    public function testTheHighestLevelAskedForASkillWins(): void
    {
        $requirements = SkillRequirements::highestOf([
            [['skillId' => self::GUNNERY, 'level' => 3]],
            [['skillId' => self::GUNNERY, 'level' => 5]],
            [['skillId' => self::GUNNERY, 'level' => 4]],
        ]);

        self::assertSame([['skillId' => self::GUNNERY, 'level' => 5]], $requirements);
    }

    public function testTheSkillsOfEveryTypeAreUnitedInTheOrderTheyFirstAppear(): void
    {
        $requirements = SkillRequirements::highestOf([
            [['skillId' => self::MINMATAR_FRIGATE, 'level' => 1]],
            [['skillId' => self::GUNNERY, 'level' => 3], ['skillId' => self::DRONES, 'level' => 2]],
            [['skillId' => self::MINMATAR_FRIGATE, 'level' => 4]],
        ]);

        self::assertSame(
            [
                ['skillId' => self::MINMATAR_FRIGATE, 'level' => 4],
                ['skillId' => self::GUNNERY, 'level' => 3],
                ['skillId' => self::DRONES, 'level' => 2],
            ],
            $requirements,
        );
    }

    public function testTypesWithoutRequirementAskForNothing(): void
    {
        self::assertSame([], SkillRequirements::highestOf([[], []]));
        self::assertSame([], SkillRequirements::highestOf([]));
    }
}
