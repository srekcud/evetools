<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry;

use App\Entity\CachedCharacterSkill;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\IndustryProject;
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
use Symfony\Component\Uid\Uuid;

#[CoversClass(RunningJobsReader::class)]
#[Group('issue-2061')]
final class RunningJobsReaderTest extends TestCase
{
    private const int MASS_PRODUCTION_LEVEL = 4;
    private const int MANUFACTURING_ACTIVITY = 1;
    private const int REACTION_ACTIVITY = 9;
    private const int UNMAPPED_ACTIVITY = 99;
    private const int PRODUCT_TYPE_ID = 12005;
    private const string PROJECT_ID = '0192f5c2-7c3e-7d4a-9b1e-3f6a2c8d5061';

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

    public function testItDescribesEachCharacterAndEachRunningJobFieldByField(): void
    {
        $user = new User();
        $character = (new Character())->setEveCharacterId(2_061_003)->setName('Aria Solberg');
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $later = $this->job(10, self::MANUFACTURING_ACTIVITY, 'active', '+2 days')->setRuns(3);
        $sooner = $this->job(11, self::UNMAPPED_ACTIVITY, 'active', '+1 hour')->setRuns(7);
        $twin = $this->job(12, self::MANUFACTURING_ACTIVITY, 'active', '+3 days');
        $project = $this->createStub(IndustryProject::class);
        $project->method('getId')->willReturn(Uuid::fromString(self::PROJECT_ID));
        $project->method('getName')->willReturn('Ishtar batch');
        $typeNames = $this->createMock(TypeNameResolver::class);
        $typeNames->expects(self::once())->method('findNames')->with([self::PRODUCT_TYPE_ID])->willReturn([self::PRODUCT_TYPE_ID => 'Ishtar']);
        $projectLinks = $this->createMock(IndustryProjectJobMatchRepository::class);
        $projectLinks->expects(self::once())->method('findVisibleProjectsByEsiJobIds')->with($user, [10, 11, 12])->willReturn([10 => $project]);

        $reading = $this->readerOf($character, [$later, $sooner, $twin], true, $typeNames, $projectLinks)->read($user);

        self::assertSame(
            ['characterId' => 2_061_003, 'characterName' => 'Aria Solberg', 'isMain' => true, 'skillsUnknown' => false],
            array_diff_key($reading['characters'][0], ['slots' => null]),
        );
        $endDates = array_column($reading['timeline'], 'endDate');
        self::assertSame([11, 10, 12], array_column($reading['timeline'], 'jobId'));
        self::assertSame(
            [
                'jobId' => 10,
                'characterName' => 'Aria Solberg',
                'productTypeId' => self::PRODUCT_TYPE_ID,
                'productTypeName' => 'Ishtar',
                'activityType' => 'manufacturing',
                'runs' => 3,
                'timeLeftSeconds' => $reading['timeline'][1]['timeLeftSeconds'],
                'endDate' => $endDates[1],
                'project' => ['id' => self::PROJECT_ID, 'name' => 'Ishtar batch'],
            ],
            $reading['timeline'][1],
        );
        self::assertEqualsWithDelta(2 * 86_400, $reading['timeline'][1]['timeLeftSeconds'], 5);
        self::assertSame('unknown', $reading['timeline'][0]['activityType']);
        self::assertSame(7, $reading['timeline'][0]['runs']);
        self::assertNull($reading['timeline'][0]['project']);
    }

    public function testItNeverInventsAMaximumForACharacterWithoutCachedSkills(): void
    {
        $character = (new Character())->setEveCharacterId(2_061_002)->setName('Brann Holt');
        $reading = $this->readerOf($character, [$this->job(5, self::MANUFACTURING_ACTIVITY, 'active', '+1 day')], false)->read($this->createStub(User::class));

        self::assertTrue($reading['characters'][0]['skillsUnknown']);
        self::assertSame(['used' => 1, 'max' => null], $reading['characters'][0]['slots']['manufacturing']);
    }

    public function testItListsTheMainCharacterFirstThenTheOthersByName(): void
    {
        $user = new User();
        $zed = (new Character())->setEveCharacterId(1)->setName('Zed');
        $main = (new Character())->setEveCharacterId(2)->setName('Yara');
        $alpha = (new Character())->setEveCharacterId(3)->setName('Alpha');
        foreach ([$zed, $main, $alpha] as $character) {
            $user->addCharacter($character);
        }
        $user->setMainCharacter($main);
        $characters = $this->createStub(CharacterRepository::class);
        $characters->method('findByUser')->willReturn([$zed, $main, $alpha]);
        $jobRepository = $this->createStub(CachedIndustryJobRepository::class);
        $jobRepository->method('findActiveJobsByCharacter')->willReturn([]);
        $skills = $this->createStub(CachedCharacterSkillRepository::class);
        $skills->method('hasCachedSkills')->willReturn(false);

        $reading = (new RunningJobsReader($characters, $jobRepository, $skills, $this->createStub(TypeNameResolver::class), $this->createStub(IndustryProjectJobMatchRepository::class)))->read($user);

        self::assertSame(['Yara', 'Alpha', 'Zed'], array_column($reading['characters'], 'characterName'));
    }

    #[Group('issue-2056')]
    public function testCharacterSlotsCountTheSlotsLikeTheFullReadingWithoutResolvingTypeNamesNorProjects(): void
    {
        $character = (new Character())->setEveCharacterId(2_056_001)->setName('Aria Solberg');
        $jobs = [
            $this->job(1, self::MANUFACTURING_ACTIVITY, 'active', '+2 hours'),
            $this->job(2, self::MANUFACTURING_ACTIVITY, 'active', '+1 day'),
            $this->job(3, self::MANUFACTURING_ACTIVITY, 'active', '-5 minutes'),
            $this->job(4, self::REACTION_ACTIVITY, 'paused', '+1 day'),
        ];
        $typeNames = $this->createMock(TypeNameResolver::class);
        $typeNames->expects(self::never())->method('findNames');
        $projectLinks = $this->createMock(IndustryProjectJobMatchRepository::class);
        $projectLinks->expects(self::never())->method('findVisibleProjectsByEsiJobIds');
        $reader = $this->readerOf($character, $jobs, true, $typeNames, $projectLinks);
        $user = $this->createStub(User::class);

        $slots = $reader->characterSlots($user);

        self::assertSame(['used' => 2, 'max' => 1 + self::MASS_PRODUCTION_LEVEL], $slots[0]['slots']['manufacturing']);
        self::assertSame(['used' => 1, 'max' => 1], $slots[0]['slots']['reaction']);
        self::assertFalse($slots[0]['skillsUnknown']);
        self::assertSame(
            $this->readerOf($character, $jobs, true)->read($user)['characters'],
            $slots,
        );
    }

    #[Group('issue-2056')]
    public function testCharacterSlotsNeverInventAMaximumForACharacterWithoutCachedSkills(): void
    {
        $character = (new Character())->setEveCharacterId(2_056_002)->setName('Brann Holt');

        $slots = $this->readerOf($character, [$this->job(5, self::MANUFACTURING_ACTIVITY, 'active', '+1 day')], false)->characterSlots($this->createStub(User::class));

        self::assertTrue($slots[0]['skillsUnknown']);
        self::assertSame(['used' => 1, 'max' => null], $slots[0]['slots']['manufacturing']);
    }

    /**
     * @param list<CachedIndustryJob> $jobs
     */
    private function readerOf(Character $character, array $jobs, bool $hasSkills, ?TypeNameResolver $typeNames = null, ?IndustryProjectJobMatchRepository $projectLinks = null): RunningJobsReader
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
        if ($typeNames === null) {
            $typeNames = $this->createStub(TypeNameResolver::class);
            $typeNames->method('findNames')->willReturn([]);
        }
        if ($projectLinks === null) {
            $projectLinks = $this->createStub(IndustryProjectJobMatchRepository::class);
            $projectLinks->method('findVisibleProjectsByEsiJobIds')->willReturn([]);
        }

        return new RunningJobsReader($characters, $jobRepository, $skills, $typeNames, $projectLinks);
    }

    private function job(int $jobId, int $activityId, string $status, string $endsAt): CachedIndustryJob
    {
        return (new CachedIndustryJob())
            ->setJobId($jobId)
            ->setActivityId($activityId)
            ->setProductTypeId(self::PRODUCT_TYPE_ID)
            ->setRuns(2)
            ->setStatus($status)
            ->setStartDate(new \DateTimeImmutable('-1 hour'))
            ->setEndDate(new \DateTimeImmutable($endsAt))
            ->setCachedAt(new \DateTimeImmutable());
    }
}
