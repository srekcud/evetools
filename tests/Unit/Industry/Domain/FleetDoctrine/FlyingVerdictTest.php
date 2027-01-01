<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain\FleetDoctrine;

use App\Industry\Domain\CharacterSkills;
use App\Industry\Domain\FleetDoctrine\FlyingVerdict;
use App\Industry\Domain\MissingSkillsRule;
use App\Industry\Domain\SkillCoverage;
use App\Industry\Domain\SkillGap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlyingVerdict::class)]
#[Group('issue-2219')]
final class FlyingVerdictTest extends TestCase
{
    private const int SKILL_A = 3300;
    private const int SKILL_B = 3330;

    public function testSynchronisedCharacterHoldingEverySkillAtTheRequiredLevelCanFly(): void
    {
        $coverage = $this->coverageOf([self::SKILL_A => 3, self::SKILL_B => 5], CharacterSkills::synchronised([self::SKILL_A => 5, self::SKILL_B => 5]));

        self::assertSame(FlyingVerdict::CanFly, FlyingVerdict::of($coverage, false));
    }

    public function testSynchronisedCharacterBelowTheRequiredLevelCannotFlyAndTheGapNamesTheLevelHeld(): void
    {
        $coverage = $this->coverageOf([self::SKILL_A => 3, self::SKILL_B => 5], CharacterSkills::synchronised([self::SKILL_A => 2, self::SKILL_B => 5]));

        self::assertSame(FlyingVerdict::CannotFly, FlyingVerdict::of($coverage, false));
        self::assertEquals([new SkillGap(self::SKILL_A, 3, 2)], $coverage->gaps);
    }

    public function testSynchronisedCharacterWithoutTheSkillHoldsItAtLevelZeroAndCannotFly(): void
    {
        $coverage = $this->coverageOf([self::SKILL_A => 3], CharacterSkills::synchronised([self::SKILL_B => 5]));

        self::assertSame(FlyingVerdict::CannotFly, FlyingVerdict::of($coverage, false));
        self::assertEquals([new SkillGap(self::SKILL_A, 3, 0)], $coverage->gaps);
    }

    public function testCharacterNeverSynchronisedIsUnknownNeverCannotFly(): void
    {
        $coverage = $this->coverageOf([self::SKILL_A => 3], CharacterSkills::neverSynchronised());

        self::assertSame(FlyingVerdict::Unknown, FlyingVerdict::of($coverage, false));
        self::assertEquals([new SkillGap(self::SKILL_A, 3, null)], $coverage->gaps);
    }

    public function testKnownGapWinsOverUnknownGapsAndOverUnresolvedNames(): void
    {
        $coverage = new SkillCoverage([new SkillGap(self::SKILL_A, 3, null), new SkillGap(self::SKILL_B, 5, 4)]);

        self::assertSame(FlyingVerdict::CannotFly, FlyingVerdict::of($coverage, false));
        self::assertSame(FlyingVerdict::CannotFly, FlyingVerdict::of($coverage, true));
    }

    public function testFitWithUnresolvedNamesIsUnknownEvenWhenNoGapIsKnown(): void
    {
        $covered = $this->coverageOf([self::SKILL_A => 3], CharacterSkills::synchronised([self::SKILL_A => 5]));

        self::assertSame(FlyingVerdict::Unknown, FlyingVerdict::of($covered, true));
    }

    public function testFitWithoutAnyRequirementCanBeFlownByAnyoneIncludingACharacterNeverSynchronised(): void
    {
        $coverage = $this->coverageOf([], CharacterSkills::neverSynchronised());

        self::assertSame(FlyingVerdict::CanFly, FlyingVerdict::of($coverage, false));
    }

    public function testVerdictValuesAreTheOnesOfTheApi(): void
    {
        self::assertSame(['can_fly', 'unknown', 'cannot_fly'], array_column(FlyingVerdict::cases(), 'value'));
    }

    public function testRankValuesAreZeroOneAndTwo(): void
    {
        self::assertSame([0, 1, 2], [FlyingVerdict::CanFly->rank(), FlyingVerdict::Unknown->rank(), FlyingVerdict::CannotFly->rank()]);
    }

    public function testRankSortsCanFlyThenUnknownThenCannotFly(): void
    {
        $verdicts = [FlyingVerdict::CannotFly, FlyingVerdict::CanFly, FlyingVerdict::Unknown];

        usort($verdicts, static fn (FlyingVerdict $left, FlyingVerdict $right): int => $left->rank() <=> $right->rank());

        self::assertSame([FlyingVerdict::CanFly, FlyingVerdict::Unknown, FlyingVerdict::CannotFly], $verdicts);
    }

    private function coverageOf(array $levelRequiredBySkillId, CharacterSkills $character): SkillCoverage
    {
        $requirements = [];
        foreach ($levelRequiredBySkillId as $skillId => $level) {
            $requirements[] = ['skillId' => $skillId, 'level' => $level];
        }

        return MissingSkillsRule::coverageOf($requirements, $character);
    }
}
