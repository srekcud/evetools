<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry;

use App\Entity\CachedCharacterSkill;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CharacterRepository;
use App\Repository\IndustryProjectJobMatchRepository;
use App\Service\Industry\RunningJobsReader;
use App\Service\TypeNameResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(RunningJobsReader::class)]
#[Group('issue-2061')]
final class RunningJobsReaderTest extends TestCase
{
    private const int MASS_PRODUCTION_LEVEL = 4;
    private const int MANUFACTURING_ACTIVITY = 1;
    private const int REACTION_ACTIVITY = 9;

    public function testItCountsTheSlotsOfEveryJobThatStillHoldsOneAndListsOnlyTheActiveJobsEndingInTheFuture(): void
    {
        $character = (new Character())->setEveCharacterId(2_061_001)->setName('Aria Solberg');
        $jobs = [
            $this->job(1, self::MANUFACTURING_ACTIVITY, 'active', '+2 hours'),
            $this->job(2, self::MANUFACTURING_ACTIVITY, 'active', '+1 day'),
            $this->job(3, self::MANUFACTURING_ACTIVITY, 'active', '-5 minutes'),
            $this->job(4, self::REACTION_ACTIVITY, 'paused', '+1 day'),
        ];
        $reading = $this->readerOf($character, $jobs, true)->read($this->createStub(User::class));

        self::assertSame(['used' => 2, 'max' => 1 + self::MASS_PRODUCTION_LEVEL], $reading['characters'][0]['slots']['manufacturing']);
        self::assertSame(['used' => 1, 'max' => 1], $reading['characters'][0]['slots']['reaction']);
        self::assertSame(['used' => 0, 'max' => 1], $reading['characters'][0]['slots']['science']);
        self::assertFalse($reading['characters'][0]['skillsUnknown']);
        self::assertSame([1, 2], array_column($reading['timeline'], 'jobId'));
    }

    public function testItNeverInventsAMaximumForACharacterWithoutCachedSkills(): void
    {
        $character = (new Character())->setEveCharacterId(2_061_002)->setName('Brann Holt');
        $reading = $this->readerOf($character, [$this->job(5, self::MANUFACTURING_ACTIVITY, 'active', '+1 day')], false)->read($this->createStub(User::class));

        self::assertTrue($reading['characters'][0]['skillsUnknown']);
        self::assertSame(['used' => 1, 'max' => null], $reading['characters'][0]['slots']['manufacturing']);
    }

    /**
     * @param list<CachedIndustryJob> $jobs
     */
    private function readerOf(Character $character, array $jobs, bool $hasSkills): RunningJobsReader
    {
        $characters = $this->createStub(CharacterRepository::class);
        $characters->method('findByUser')->willReturn([$character]);
        $jobRepository = $this->createStub(CachedIndustryJobRepository::class);
        $jobRepository->method('findActiveJobsByCharacter')->willReturn($jobs);
        $skills = $this->createStub(CachedCharacterSkillRepository::class);
        $skills->method('hasCachedSkills')->willReturn($hasSkills);
        $skills->method('findSlotSkillsForCharacter')->willReturn([
            CachedCharacterSkill::SKILL_MASS_PRODUCTION => (new CachedCharacterSkill())->setSkillId(CachedCharacterSkill::SKILL_MASS_PRODUCTION)->setLevel(self::MASS_PRODUCTION_LEVEL),
        ]);
        $typeNames = $this->createStub(TypeNameResolver::class);
        $typeNames->method('findNames')->willReturn([]);
        $projectLinks = $this->createStub(IndustryProjectJobMatchRepository::class);
        $projectLinks->method('findVisibleProjectsByEsiJobIds')->willReturn([]);

        return new RunningJobsReader($characters, $jobRepository, $skills, $typeNames, $projectLinks);
    }

    private function job(int $jobId, int $activityId, string $status, string $endsAt): CachedIndustryJob
    {
        return (new CachedIndustryJob())
            ->setJobId($jobId)
            ->setActivityId($activityId)
            ->setProductTypeId(12005)
            ->setRuns(2)
            ->setStatus($status)
            ->setStartDate(new \DateTimeImmutable('-1 hour'))
            ->setEndDate(new \DateTimeImmutable($endsAt))
            ->setCachedAt(new \DateTimeImmutable());
    }
}
