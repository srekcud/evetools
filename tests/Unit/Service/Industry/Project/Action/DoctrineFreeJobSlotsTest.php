<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Entity\CachedCharacterSkill;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\ProjectProductionSettings;
use App\Entity\User;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CharacterRepository;
use App\Service\Industry\Project\Action\DoctrineFreeJobSlots;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctrineFreeJobSlots::class)]
#[Group('issue-1737')]
final class DoctrineFreeJobSlotsTest extends TestCase
{
    private const int MANUFACTURING_ACTIVITY = 1;
    private const int COPYING_ACTIVITY = 5;
    private const int REACTION_ACTIVITY = 11;
    private const int ALPHA_EVE_ID = 9_001;
    private const int BRAVO_EVE_ID = 9_002;
    private const int CHARLIE_EVE_ID = 9_003;

    public function testFreeSlotsAreTheSlotsOfTheSkillsMinusTheActiveJobsOfAnyProject(): void
    {
        $alpha = $this->character('Alpha', self::ALPHA_EVE_ID);
        $slots = $this->freeSlots(
            [$alpha],
            [self::ALPHA_EVE_ID => [CachedCharacterSkill::SKILL_MASS_PRODUCTION => 4, CachedCharacterSkill::SKILL_MASS_REACTIONS => 2]],
            [self::ALPHA_EVE_ID => [$this->activeJob(self::MANUFACTURING_ACTIVITY), $this->activeJob(self::REACTION_ACTIVITY), $this->activeJob(self::REACTION_ACTIVITY), $this->activeJob(self::COPYING_ACTIVITY)]],
        );

        $free = $slots->of(new IndustryProject(new User()), new User());

        self::assertSame(['Alpha' => 4], $free->manufacturing);
        self::assertSame(['Alpha' => 1], $free->reaction);
    }

    public function testJobThatEndedButIsStillActiveInTheCacheNoLongerHoldsASlot(): void
    {
        $alpha = $this->character('Alpha', self::ALPHA_EVE_ID);
        $slots = $this->freeSlots(
            [$alpha],
            [self::ALPHA_EVE_ID => [CachedCharacterSkill::SKILL_MASS_PRODUCTION => 1]],
            [self::ALPHA_EVE_ID => [$this->activeJob(self::MANUFACTURING_ACTIVITY, new \DateTimeImmutable('-1 hour'))]],
        );

        self::assertSame(2, $slots->of(new IndustryProject(new User()), new User())->manufacturing['Alpha']);
    }

    public function testFullyBusyCharacterHasNoFreeSlotNotANegativeOne(): void
    {
        $alpha = $this->character('Alpha', self::ALPHA_EVE_ID);
        $slots = $this->freeSlots(
            [$alpha],
            [self::ALPHA_EVE_ID => []],
            [self::ALPHA_EVE_ID => [$this->activeJob(self::MANUFACTURING_ACTIVITY), $this->activeJob(self::MANUFACTURING_ACTIVITY)]],
        );

        self::assertSame(0, $slots->of(new IndustryProject(new User()), new User())->manufacturing['Alpha']);
    }

    public function testCharacterWhoseSkillsWereNeverSynchronisedIsLeftOutNotCountedAsFree(): void
    {
        $alpha = $this->character('Alpha', self::ALPHA_EVE_ID);
        $bravo = $this->character('Bravo', self::BRAVO_EVE_ID);
        $slots = $this->freeSlots([$alpha, $bravo], [self::ALPHA_EVE_ID => []], []);

        $free = $slots->of(new IndustryProject(new User()), new User());

        self::assertSame(['Alpha' => 1], $free->manufacturing);
        self::assertSame(['Alpha' => 1], $free->reaction);
    }

    public function testOwnerWithChosenProducerCharactersOnlyEngagesThose(): void
    {
        $alpha = $this->character('Alpha', self::ALPHA_EVE_ID);
        $bravo = $this->character('Bravo', self::BRAVO_EVE_ID);
        $charlie = $this->character('Charlie', self::CHARLIE_EVE_ID);
        $owner = new User();
        $project = (new IndustryProject($owner))->changeProductionSettings(ProjectProductionSettings::defaults()->withProducerCharacterIds([self::BRAVO_EVE_ID]));
        $skills = [self::ALPHA_EVE_ID => [], self::BRAVO_EVE_ID => [], self::CHARLIE_EVE_ID => []];

        $slots = $this->freeSlots([$alpha, $bravo, $charlie], $skills, [])->of($project, $owner);

        self::assertSame(['Bravo'], array_keys($slots->manufacturing));
    }

    public function testViewerThatIsNotTheOwnerEngagesAllHisCharacters(): void
    {
        $alpha = $this->character('Alpha', self::ALPHA_EVE_ID);
        $bravo = $this->character('Bravo', self::BRAVO_EVE_ID);
        $project = (new IndustryProject(new User()))->changeProductionSettings(ProjectProductionSettings::defaults()->withProducerCharacterIds([self::CHARLIE_EVE_ID]));

        $slots = $this->freeSlots([$alpha, $bravo], [self::ALPHA_EVE_ID => [], self::BRAVO_EVE_ID => []], [])->of($project, new User());

        self::assertSame(['Alpha', 'Bravo'], array_keys($slots->manufacturing));
    }

    public function testTheCharactersOfTheViewerAreReadOnceForAllTheProjectsOfARequest(): void
    {
        $alpha = $this->character('Alpha', self::ALPHA_EVE_ID);
        $characterRepository = $this->createMock(CharacterRepository::class);
        $characterRepository->expects(self::once())->method('findByUser')->willReturn([$alpha]);
        $skillRepository = $this->createStub(CachedCharacterSkillRepository::class);
        $skillRepository->method('hasCachedSkills')->willReturn(true);
        $jobRepository = $this->createStub(CachedIndustryJobRepository::class);
        $slots = new DoctrineFreeJobSlots($characterRepository, $skillRepository, $jobRepository);
        $viewer = new User();

        $first = $slots->of(new IndustryProject(new User()), $viewer);
        $second = $slots->of(new IndustryProject(new User()), $viewer);

        self::assertEquals($first, $second);
    }

    public function testResetForgetsTheCharactersSoTheNextRequestReadsThemAgain(): void
    {
        $characterRepository = $this->createMock(CharacterRepository::class);
        $characterRepository->expects(self::exactly(2))->method('findByUser')->willReturn([]);
        $slots = new DoctrineFreeJobSlots($characterRepository, $this->createStub(CachedCharacterSkillRepository::class), $this->createStub(CachedIndustryJobRepository::class));
        $viewer = new User();

        $slots->of(new IndustryProject(new User()), $viewer);
        $slots->reset();
        $slots->of(new IndustryProject(new User()), $viewer);
    }

    private function character(string $name, int $eveCharacterId): Character
    {
        return (new Character())->setName($name)->setEveCharacterId($eveCharacterId);
    }

    private function activeJob(int $activityId, ?\DateTimeImmutable $endDate = null): CachedIndustryJob
    {
        return (new CachedIndustryJob())->setActivityId($activityId)->setStatus(CachedIndustryJob::STATUS_ACTIVE)->setEndDate($endDate ?? new \DateTimeImmutable('+1 day'));
    }

    /**
     * @param list<Character> $characters
     * @param array<int, array<int, int>> $skillLevelsByEveId only the characters listed here have synchronised skills
     * @param array<int, list<CachedIndustryJob>> $jobsByEveId
     */
    private function freeSlots(array $characters, array $skillLevelsByEveId, array $jobsByEveId): DoctrineFreeJobSlots
    {
        $characterRepository = $this->createStub(CharacterRepository::class);
        $characterRepository->method('findByUser')->willReturn($characters);

        $skillRepository = $this->createStub(CachedCharacterSkillRepository::class);
        $skillRepository->method('hasCachedSkills')->willReturnCallback(static fn (Character $character): bool => isset($skillLevelsByEveId[$character->getEveCharacterId()]));
        $skillRepository->method('findSlotSkillsForCharacter')->willReturnCallback(static function (Character $character) use ($skillLevelsByEveId): array {
            $skills = [];
            foreach ($skillLevelsByEveId[$character->getEveCharacterId()] ?? [] as $skillId => $level) {
                $skills[$skillId] = (new CachedCharacterSkill())->setSkillId($skillId)->setLevel($level);
            }

            return $skills;
        });

        $jobRepository = $this->createStub(CachedIndustryJobRepository::class);
        $jobRepository->method('findActiveJobsByCharacter')->willReturnCallback(static fn (Character $character): array => $jobsByEveId[$character->getEveCharacterId()] ?? []);

        return new DoctrineFreeJobSlots($characterRepository, $skillRepository, $jobRepository);
    }
}
