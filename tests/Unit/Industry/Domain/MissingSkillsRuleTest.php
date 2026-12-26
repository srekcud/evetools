<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\CharacterSkills;
use App\Industry\Domain\MissingSkillsRule;
use App\Industry\Domain\SkillCoverage;
use App\Industry\Domain\SkillGap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(MissingSkillsRule::class)]
#[CoversClass(CharacterSkills::class)]
#[CoversClass(SkillCoverage::class)]
#[CoversClass(SkillGap::class)]
#[Group('issue-1753')]
final class MissingSkillsRuleTest extends TestCase
{
    private const int MECHANICAL_ENGINEERING = 3_380;
    private const int ADVANCED_SMALL_SHIP = 3_333;
    private const int INDUSTRY = 3_380_000;

    public function testSkillHeldAtTheRequiredLevelOrAboveIsNotAGap(): void
    {
        $coverage = MissingSkillsRule::coverageOf(
            [['skillId' => self::MECHANICAL_ENGINEERING, 'level' => 4], ['skillId' => self::ADVANCED_SMALL_SHIP, 'level' => 3]],
            CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 5, self::ADVANCED_SMALL_SHIP => 3]),
        );

        $this->assertTrue($coverage->isCovered());
        $this->assertSame([], $coverage->gaps);
    }

    public function testSkillBelowTheRequiredLevelIsAGapWithTheLevelHeld(): void
    {
        $coverage = MissingSkillsRule::coverageOf(
            [['skillId' => self::MECHANICAL_ENGINEERING, 'level' => 5]],
            CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 3]),
        );

        $this->assertEquals([new SkillGap(self::MECHANICAL_ENGINEERING, 5, 3)], $coverage->gaps);
        $this->assertSame([1, 0], [$coverage->knownMissingCount(), $coverage->unknownCount()]);
    }

    public function testSkillAbsentFromASynchronisedCharacterIsUntrainedSoZero(): void
    {
        $coverage = MissingSkillsRule::coverageOf(
            [['skillId' => self::ADVANCED_SMALL_SHIP, 'level' => 1]],
            CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 5]),
        );

        $this->assertEquals([new SkillGap(self::ADVANCED_SMALL_SHIP, 1, 0)], $coverage->gaps);
    }

    public function testEverySkillOfACharacterNeverSynchronisedIsUnknownNotZero(): void
    {
        $coverage = MissingSkillsRule::coverageOf(
            [['skillId' => self::MECHANICAL_ENGINEERING, 'level' => 4], ['skillId' => self::ADVANCED_SMALL_SHIP, 'level' => 3]],
            CharacterSkills::neverSynchronised(),
        );

        $this->assertFalse($coverage->isCovered());
        $this->assertEquals([new SkillGap(self::MECHANICAL_ENGINEERING, 4, null), new SkillGap(self::ADVANCED_SMALL_SHIP, 3, null)], $coverage->gaps);
        $this->assertSame([0, 2], [$coverage->knownMissingCount(), $coverage->unknownCount()]);
    }

    public function testNoRequirementIsAlwaysCoveredEvenWhenTheSkillsAreUnknown(): void
    {
        $this->assertTrue(MissingSkillsRule::coverageOf([], CharacterSkills::neverSynchronised())->isCovered());
    }

    public function testBestCharacterHasTheFewestKnownMissingSkillsThenTheFewestUnknown(): void
    {
        $requirements = [['skillId' => self::MECHANICAL_ENGINEERING, 'level' => 4], ['skillId' => self::ADVANCED_SMALL_SHIP, 'level' => 3], ['skillId' => self::INDUSTRY, 'level' => 1]];

        $best = MissingSkillsRule::bestCoverage($requirements, [
            CharacterSkills::synchronised([]),
            CharacterSkills::neverSynchronised(),
            CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 4, self::INDUSTRY => 1]),
        ]);

        $this->assertEquals([new SkillGap(self::ADVANCED_SMALL_SHIP, 3, 0)], $best?->gaps);
    }

    public function testCharacterThatCoversTheRequirementsWinsOverOneThatMayOrMayNot(): void
    {
        $requirements = [['skillId' => self::MECHANICAL_ENGINEERING, 'level' => 4]];

        $best = MissingSkillsRule::bestCoverage($requirements, [CharacterSkills::neverSynchronised(), CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 4])]);

        $this->assertTrue($best?->isCovered());
    }

    public function testWithoutAnyCharacterThereIsNoCoverage(): void
    {
        $this->assertNull(MissingSkillsRule::bestCoverage([['skillId' => self::MECHANICAL_ENGINEERING, 'level' => 4]], []));
    }

    public function testStepIsNotFlaggedWithoutRequirementOrWithoutAnyCharacter(): void
    {
        $this->assertNull(MissingSkillsRule::uncoveredBy([], [CharacterSkills::synchronised([])], []));
        $this->assertNull(MissingSkillsRule::uncoveredBy([['skillId' => self::INDUSTRY, 'level' => 1]], [], []));
    }

    public function testStepIsNotFlaggedWhenOneAssignedCharacterCoversIt(): void
    {
        $requirements = [['skillId' => self::INDUSTRY, 'level' => 3]];

        $flag = MissingSkillsRule::uncoveredBy($requirements, [CharacterSkills::synchronised([]), CharacterSkills::synchronised([self::INDUSTRY => 3])], [CharacterSkills::synchronised([])]);

        $this->assertNull($flag);
    }

    public function testAssignedCharactersDecideBeforeTheCandidatesOfTheProject(): void
    {
        $requirements = [['skillId' => self::INDUSTRY, 'level' => 3]];

        $flag = MissingSkillsRule::uncoveredBy($requirements, [CharacterSkills::synchronised([self::INDUSTRY => 1])], [CharacterSkills::synchronised([self::INDUSTRY => 5])]);

        $this->assertEquals([new SkillGap(self::INDUSTRY, 3, 1)], $flag?->gaps);
    }

    public function testWithoutAssignedCharacterTheCandidatesDecide(): void
    {
        $requirements = [['skillId' => self::INDUSTRY, 'level' => 3]];

        $this->assertNull(MissingSkillsRule::uncoveredBy($requirements, [], [CharacterSkills::synchronised([]), CharacterSkills::synchronised([self::INDUSTRY => 4])]));
        $this->assertEquals([new SkillGap(self::INDUSTRY, 3, 2)], MissingSkillsRule::uncoveredBy($requirements, [], [CharacterSkills::synchronised([self::INDUSTRY => 2])])?->gaps);
    }

    public function testStepWhoseOnlyCandidateIsNeverSynchronisedIsFlaggedAsUnknownNotMissing(): void
    {
        $flag = MissingSkillsRule::uncoveredBy([['skillId' => self::INDUSTRY, 'level' => 3]], [], [CharacterSkills::neverSynchronised()]);

        $this->assertEquals([new SkillGap(self::INDUSTRY, 3, null)], $flag?->gaps);
    }

    public function testBestCharacterListedFirstIsKeptOverAWorseOneListedAfter(): void
    {
        $requirements = [['skillId' => self::MECHANICAL_ENGINEERING, 'level' => 4], ['skillId' => self::INDUSTRY, 'level' => 2]];

        $best = MissingSkillsRule::bestCoverage($requirements, [
            CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 4, self::INDUSTRY => 1]),
            CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 2]),
        ]);

        $this->assertEquals([new SkillGap(self::INDUSTRY, 2, 1)], $best?->gaps);
    }

    public function testFirstCharacterIsKeptWhenTwoCharactersMissAsManySkills(): void
    {
        $requirements = [['skillId' => self::MECHANICAL_ENGINEERING, 'level' => 5], ['skillId' => self::ADVANCED_SMALL_SHIP, 'level' => 4]];

        $best = MissingSkillsRule::bestCoverage($requirements, [
            CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 3, self::ADVANCED_SMALL_SHIP => 4]),
            CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 5, self::ADVANCED_SMALL_SHIP => 2]),
        ]);

        $this->assertEquals([new SkillGap(self::MECHANICAL_ENGINEERING, 5, 3)], $best?->gaps);
    }

    public function testCoverageMixingKnownAndUnknownGapsCountsEachKindApart(): void
    {
        $coverage = new SkillCoverage([
            new SkillGap(self::MECHANICAL_ENGINEERING, 5, 2),
            new SkillGap(self::ADVANCED_SMALL_SHIP, 3, null),
            new SkillGap(self::INDUSTRY, 4, 0),
        ]);

        $this->assertFalse($coverage->isCovered());
        $this->assertSame([2, 1], [$coverage->knownMissingCount(), $coverage->unknownCount()]);
    }

    public function testGapIsUnknownOnlyWhenTheHeldLevelIsUnknown(): void
    {
        $this->assertTrue((new SkillGap(self::INDUSTRY, 3, null))->isUnknown());
        $this->assertFalse((new SkillGap(self::INDUSTRY, 3, 0))->isUnknown());
    }
}
