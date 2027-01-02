<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry;

use App\Entity\CachedCharacterSkill;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryStockpileTarget;
use App\Entity\User;
use App\Industry\Application\FacilityNames;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CharacterRepository;
use App\Repository\IndustryProjectJobMatchRepository;
use App\Repository\IndustryStockpileTargetRepository;
use App\Service\Industry\Project\OpenProjectStepsToLaunch;
use App\Service\Industry\Project\StepToLaunch;
use App\Service\Industry\SlotTrackerService;
use App\Service\TypeNameResolver;
use App\Tests\Unit\Support\LocatedQuantities;
use App\Tests\Unit\Support\StubsPersonalStockReader;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(SlotTrackerService::class)]
#[AllowMockObjectsWithoutExpectations]
class SlotTrackerServiceTest extends TestCase
{
    use ResolvesTypeNamesFromSde;
    use StubsPersonalStockReader;

    private CharacterRepository&MockObject $characterRepository;
    private CachedIndustryJobRepository&MockObject $jobRepository;
    private CachedCharacterSkillRepository&MockObject $skillRepository;
    private FacilityNames&MockObject $facilityNames;
    private TypeNameResolver&MockObject $typeNameResolver;
    private IndustryStockpileTargetRepository&MockObject $stockpileTargetRepository;
    private CachedAssetRepository&MockObject $assetRepository;
    private IndustryProjectJobMatchRepository&MockObject $projectJobMatchRepository;
    private OpenProjectStepsToLaunch&MockObject $openProjectSteps;
    private SlotTrackerService $service;
    private User&MockObject $user;
    private array $characterIdsWithoutCachedSkills = [];
    private array $stepsToLaunch = [];
    private int $stepReadCount = 0;

    private array $requestedSlotCategories = [];

    protected function setUp(): void
    {
        $this->characterRepository = $this->createMock(CharacterRepository::class);
        $this->jobRepository = $this->createMock(CachedIndustryJobRepository::class);
        $this->skillRepository = $this->createMock(CachedCharacterSkillRepository::class);
        $this->facilityNames = $this->createMock(FacilityNames::class);
        $this->typeNameResolver = $this->createMock(TypeNameResolver::class);
        $this->stockpileTargetRepository = $this->createMock(IndustryStockpileTargetRepository::class);
        $this->assetRepository = $this->createMock(CachedAssetRepository::class);
        $this->projectJobMatchRepository = $this->createMock(IndustryProjectJobMatchRepository::class);
        $this->openProjectSteps = $this->createMock(OpenProjectStepsToLaunch::class);
        $this->openProjectSteps->method('firstStepsOf')->willReturnCallback(function (User $user, array $slotCategories): array {
            ++$this->stepReadCount;
            $this->requestedSlotCategories = $slotCategories;
            $firstSteps = [];
            foreach ($this->stepsToLaunch as $step) {
                if (in_array($step->slotCategory, $slotCategories, true)) {
                    $firstSteps[$step->slotCategory] ??= $step;
                }
            }

            return $firstSteps;
        });
        $this->skillRepository->method('hasCachedSkills')->willReturnCallback(
            fn (Character $character): bool => !in_array($character->getEveCharacterId(), $this->characterIdsWithoutCachedSkills, true),
        );

        $this->service = new SlotTrackerService(
            $this->characterRepository,
            $this->jobRepository,
            $this->skillRepository,
            $this->facilityNames,
            $this->typeNameResolver,
            $this->stockpileTargetRepository,
            $this->personalStockReaderOn($this->assetRepository),
            $this->projectJobMatchRepository,
            $this->openProjectSteps,
        );

        $this->user = $this->createMock(User::class);
    }

    public function testCalculateManufacturingMaxSlots(): void
    {
        $skills = $this->buildSkillMap([
            CachedCharacterSkill::SKILL_MASS_PRODUCTION => 5,
            CachedCharacterSkill::SKILL_ADVANCED_MASS_PRODUCTION => 5,
        ]);

        $result = SlotTrackerService::calculateMaxSlots($skills);

        $this->assertSame(11, $result['manufacturing']);
    }

    public function testCalculateReactionMaxSlots(): void
    {
        $skills = $this->buildSkillMap([
            CachedCharacterSkill::SKILL_MASS_REACTIONS => 5,
            CachedCharacterSkill::SKILL_ADVANCED_REACTIONS => 5,
        ]);

        $result = SlotTrackerService::calculateMaxSlots($skills);

        $this->assertSame(11, $result['reaction']);
    }

    public function testCalculateScienceMaxSlots(): void
    {
        $skills = $this->buildSkillMap([
            CachedCharacterSkill::SKILL_LABORATORY_OPERATION => 5,
            CachedCharacterSkill::SKILL_ADVANCED_LABORATORY_OPERATION => 5,
        ]);

        $result = SlotTrackerService::calculateMaxSlots($skills);

        $this->assertSame(11, $result['science']);
    }

    public function testNoSkillsDefaultsToBaseSlot(): void
    {
        $result = SlotTrackerService::calculateMaxSlots([]);

        $this->assertSame(1, $result['manufacturing']);
        $this->assertSame(1, $result['reaction']);
        $this->assertSame(1, $result['science']);
    }

    public function testPartialSkillLevels(): void
    {
        $skills = $this->buildSkillMap([
            CachedCharacterSkill::SKILL_MASS_PRODUCTION => 3,
            // No Advanced Mass Production
            CachedCharacterSkill::SKILL_MASS_REACTIONS => 2,
            CachedCharacterSkill::SKILL_ADVANCED_REACTIONS => 1,
        ]);

        $result = SlotTrackerService::calculateMaxSlots($skills);

        $this->assertSame(4, $result['manufacturing']); // 1 + 3 + 0
        $this->assertSame(4, $result['reaction']); // 1 + 2 + 1
        $this->assertSame(1, $result['science']); // 1 + 0 + 0
    }

    /**
     * @param array{activityId: int, expectedSlot: string} $case
     */
    #[DataProvider('activitySlotProvider')]
    public function testActivityIdToSlotType(int $activityId, string $expectedSlotType): void
    {
        $this->assertSame($expectedSlotType, SlotTrackerService::getSlotCategory($activityId));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function activitySlotProvider(): iterable
    {
        yield 'manufacturing' => [1, 'manufacturing'];
        yield 'reaction (9)' => [9, 'reaction'];
        yield 'reaction (11)' => [11, 'reaction'];
        yield 'research_te' => [3, 'science'];
        yield 'research_me' => [4, 'science'];
        yield 'copying' => [5, 'science'];
        yield 'reverse_engineering' => [7, 'science'];
        yield 'invention' => [8, 'science'];
    }

    /**
     * @param array{activityId: int, expectedType: string} $case
     */
    #[DataProvider('activityTypeProvider')]
    public function testActivityIdToActivityType(int $activityId, string $expectedType): void
    {
        $this->assertSame($expectedType, SlotTrackerService::getActivityType($activityId));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function activityTypeProvider(): iterable
    {
        yield 'manufacturing' => [1, 'manufacturing'];
        yield 'research_te' => [3, 'research_te'];
        yield 'research_me' => [4, 'research_me'];
        yield 'copying' => [5, 'copying'];
        yield 'reverse_engineering' => [7, 'reverse_engineering'];
        yield 'invention' => [8, 'invention'];
        yield 'reaction (9)' => [9, 'reaction'];
        yield 'reaction (11)' => [11, 'reaction'];
    }

    public function testUnknownActivityIdReturnsNull(): void
    {
        $this->assertNull(SlotTrackerService::getSlotCategory(999));
        $this->assertNull(SlotTrackerService::getActivityType(999));
    }

    public function testProgressCalculationMidway(): void
    {
        $start = new \DateTimeImmutable('2026-02-23 00:00:00');
        $end = new \DateTimeImmutable('2026-02-23 10:00:00');
        $now = new \DateTimeImmutable('2026-02-23 05:00:00');

        $progress = SlotTrackerService::calculateProgress($start, $end, $now);

        $this->assertSame(50.0, $progress);
    }

    public function testProgressCalculationCompleted(): void
    {
        $start = new \DateTimeImmutable('2026-02-23 00:00:00');
        $end = new \DateTimeImmutable('2026-02-23 10:00:00');
        $now = new \DateTimeImmutable('2026-02-23 12:00:00'); // past end

        $progress = SlotTrackerService::calculateProgress($start, $end, $now);

        $this->assertSame(100.0, $progress);
    }

    public function testProgressCalculationNotStarted(): void
    {
        $start = new \DateTimeImmutable('2026-02-23 10:00:00');
        $end = new \DateTimeImmutable('2026-02-23 20:00:00');
        $now = new \DateTimeImmutable('2026-02-23 08:00:00'); // before start

        $progress = SlotTrackerService::calculateProgress($start, $end, $now);

        $this->assertSame(0.0, $progress);
    }

    public function testProgressCalculationZeroDuration(): void
    {
        $start = new \DateTimeImmutable('2026-02-23 10:00:00');
        $end = new \DateTimeImmutable('2026-02-23 10:00:00'); // same as start
        $now = new \DateTimeImmutable('2026-02-23 10:00:00');

        $progress = SlotTrackerService::calculateProgress($start, $end, $now);

        $this->assertSame(100.0, $progress);
    }

    public function testTimeLeftCalculation(): void
    {
        $end = new \DateTimeImmutable('2026-02-23 10:00:00');
        $now = new \DateTimeImmutable('2026-02-23 07:00:00');

        $timeLeft = SlotTrackerService::calculateTimeLeft($end, $now);

        $this->assertSame(3 * 3600, $timeLeft); // 3 hours
    }

    public function testTimeLeftNeverNegative(): void
    {
        $end = new \DateTimeImmutable('2026-02-23 10:00:00');
        $now = new \DateTimeImmutable('2026-02-23 12:00:00'); // past end

        $timeLeft = SlotTrackerService::calculateTimeLeft($end, $now);

        $this->assertSame(0, $timeLeft);
    }

    public function testGlobalKpiAggregation(): void
    {
        // Two characters, each with manufacturing jobs
        $char1 = $this->createCharacterMock(1001, 'Char One', true);
        $char2 = $this->createCharacterMock(1002, 'Char Two', false);

        $this->characterRepository->method('findByUser')->willReturn([$char1, $char2]);

        // Char1: 3 manufacturing jobs, skills for 5 max manufacturing slots
        $job1 = $this->createJobMock(1, 100, 1, 10, '2026-02-23 00:00:00', '+2 days');
        $job2 = $this->createJobMock(2, 101, 1, 5, '2026-02-23 01:00:00', '+1 day');
        $job3 = $this->createJobMock(3, 102, 1, 1, '2026-02-23 02:00:00', '+3 hours');

        // Char2: 1 manufacturing job, skills for 3 max manufacturing slots
        $job4 = $this->createJobMock(4, 103, 1, 2, '2026-02-23 00:00:00', '+3 days');

        $this->jobRepository->method('findActiveJobsByCharacter')
            ->willReturnCallback(fn (Character $c) => match ($c->getEveCharacterId()) {
                1001 => [$job1, $job2, $job3],
                1002 => [$job4],
                default => [],
            });

        // Char1: Mass Production 4
        $this->skillRepository->method('findSlotSkillsForCharacter')
            ->willReturnCallback(fn (Character $c) => match ($c->getEveCharacterId()) {
                1001 => $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 4]),
                1002 => $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 2]),
                default => [],
            });

        $this->typeNameResolver->method('findNames')->willReturn([
            100 => 'Widget A', 101 => 'Widget B', 102 => 'Widget C', 103 => 'Widget D',
        ]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->facilityNames->method('nameOf')->willReturn(null);

        $result = $this->service->getSlotStatus($this->user);

        // Global manufacturing: used = 3 + 1 = 4, max = (1+4) + (1+2) = 8
        $this->assertSame(4, $result['globalKpis']['manufacturing']['used']);
        $this->assertSame(8, $result['globalKpis']['manufacturing']['max']);
        $this->assertSame(50.0, $result['globalKpis']['manufacturing']['percent']);

        // Reaction and science: no jobs, base slot per character
        $this->assertSame(0, $result['globalKpis']['reaction']['used']);
        $this->assertSame(2, $result['globalKpis']['reaction']['max']); // 1 + 1 (base per char)
        $this->assertSame(0, $result['globalKpis']['science']['used']);
        $this->assertSame(2, $result['globalKpis']['science']['max']);
    }

    public function testCharacterSortingMainFirst(): void
    {
        $charMain = $this->createCharacterMock(1001, 'Zephyr', true);
        $charAlt1 = $this->createCharacterMock(1002, 'Alpha', false);
        $charAlt2 = $this->createCharacterMock(1003, 'Bravo', false);

        $this->characterRepository->method('findByUser')->willReturn([$charAlt1, $charMain, $charAlt2]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->typeNameResolver->method('findNames')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->service->getSlotStatus($this->user);

        // Main character first, then alts alphabetically
        $this->assertSame('Zephyr', $result['characters'][0]['characterName']);
        $this->assertTrue($result['characters'][0]['isMain']);
        $this->assertSame('Alpha', $result['characters'][1]['characterName']);
        $this->assertSame('Bravo', $result['characters'][2]['characterName']);
    }

    public function testTimelineSortedByEndDate(): void
    {
        $char = $this->createCharacterMock(1001, 'Pilot', true);
        $this->characterRepository->method('findByUser')->willReturn([$char]);

        $jobLate = $this->createJobMock(1, 100, 1, 10, '2026-02-23 00:00:00', '2099-12-23 20:00:00');
        $jobEarly = $this->createJobMock(2, 101, 1, 5, '2026-02-23 01:00:00', '2099-12-23 05:00:00');
        $jobMid = $this->createJobMock(3, 102, 1, 1, '2026-02-23 02:00:00', '2099-12-23 10:00:00');

        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([$jobLate, $jobEarly, $jobMid]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->typeNameResolver->method('findNames')->willReturn([100 => 'A', 101 => 'B', 102 => 'C']);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->facilityNames->method('nameOf')->willReturn(null);

        $result = $this->service->getSlotStatus($this->user);

        // Timeline sorted by endDate ascending
        $this->assertSame(2, $result['timeline'][0]['jobId']); // earliest end
        $this->assertSame(3, $result['timeline'][1]['jobId']); // mid end
        $this->assertSame(1, $result['timeline'][2]['jobId']); // latest end
    }

    public function testEmptyCharacterList(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([]);
        $this->typeNameResolver->method('findNames')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->service->getSlotStatus($this->user);

        $this->assertEmpty($result['characters']);
        $this->assertEmpty($result['timeline']);
        $this->assertSame(0, $result['globalKpis']['manufacturing']['used']);
        $this->assertSame(0, $result['globalKpis']['manufacturing']['max']);
    }

    public function testReactionSlotsUseMassReactionsSkill(): void
    {
        // Mass Reactions (45749) at level 4, Advanced Mass Reactions at level 5
        // Expected: 1 + 4 + 5 = 10 (NOT 11)
        $skills = $this->buildSkillMap([
            CachedCharacterSkill::SKILL_MASS_REACTIONS => 4,
            CachedCharacterSkill::SKILL_ADVANCED_REACTIONS => 5,
        ]);

        $result = SlotTrackerService::calculateMaxSlots($skills);

        $this->assertSame(10, $result['reaction']);
    }

    public function testReactionSlotsIgnoresReactionsTimeSkill(): void
    {
        // SKILL_REACTIONS (45746) is the time reduction skill, not the slot skill.
        // It should NOT contribute to slot count.
        $skills = $this->buildSkillMap([
            CachedCharacterSkill::SKILL_REACTIONS => 5, // Time skill, not slot skill
        ]);

        $result = SlotTrackerService::calculateMaxSlots($skills);

        // Only base slot (1), SKILL_REACTIONS should not add slots
        $this->assertSame(1, $result['reaction']);
    }

    public function testReadyJobsCountForSlotsButNotInJobList(): void
    {
        $char = $this->createCharacterMock(1001, 'Epsilon', true);
        $this->characterRepository->method('findByUser')->willReturn([$char]);

        // 1 active science job + 1 ready (completed) science job
        $activeJob = $this->createJobMock(1, 100, 4, 1, '2026-02-23 00:00:00', '2099-12-24 10:00:00', null, 'active');
        $readyJob = $this->createJobMock(2, 101, 3, 1, '2026-02-20 00:00:00', '2026-02-22 00:00:00', null, 'ready');

        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([$activeJob, $readyJob]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_LABORATORY_OPERATION => 5])
        );
        $this->typeNameResolver->method('findNames')->willReturn([100 => 'Blueprint A', 101 => 'Blueprint B']);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->facilityNames->method('nameOf')->willReturn(null);

        $result = $this->service->getSlotStatus($this->user);

        // Both jobs count toward slot usage
        $this->assertSame(2, $result['globalKpis']['science']['used']);
        $this->assertSame(2, $result['characters'][0]['slots']['science']['used']);

        // Only the active job appears in the job list
        $this->assertCount(1, $result['characters'][0]['jobs']);
        $this->assertSame(1, $result['characters'][0]['jobs'][0]['jobId']);

        // Only the active job appears in the timeline
        $this->assertCount(1, $result['timeline']);
        $this->assertSame(1, $result['timeline'][0]['jobId']);
    }

    public function testAllReadyJobsStillCountSlotsButNoJobEntries(): void
    {
        $char = $this->createCharacterMock(1001, 'Pilot', true);
        $this->characterRepository->method('findByUser')->willReturn([$char]);

        // 2 ready manufacturing jobs, 0 active
        $readyJob1 = $this->createJobMock(1, 100, 1, 10, '2026-02-20 00:00:00', '2026-02-22 00:00:00', null, 'ready');
        $readyJob2 = $this->createJobMock(2, 101, 1, 5, '2026-02-20 00:00:00', '2026-02-22 00:00:00', null, 'ready');

        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([$readyJob1, $readyJob2]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 5])
        );
        $this->typeNameResolver->method('findNames')->willReturn([100 => 'A', 101 => 'B']);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->facilityNames->method('nameOf')->willReturn(null);

        $result = $this->service->getSlotStatus($this->user);

        // Slots are used (ready jobs occupy slots)
        $this->assertSame(2, $result['globalKpis']['manufacturing']['used']);

        // But no job entries or timeline entries (all are ready, not active)
        $this->assertEmpty($result['characters'][0]['jobs']);
        $this->assertEmpty($result['timeline']);
    }

    public function testActiveJobsWithPastEndDateDoNotCountForSlotsOrJobList(): void
    {
        $char = $this->createCharacterMock(1001, 'Researcher', true);
        $this->characterRepository->method('findByUser')->willReturn([$char]);

        // 1 active manufacturing job still running (end far in the future)
        $runningJob = $this->createJobMock(1, 100, 1, 10, '2026-02-23 00:00:00', '2099-12-25 10:00:00', null, 'active');
        // 2 active science jobs whose end_date is in the past (completed but ESI not yet updated)
        $completedResearchTe = $this->createJobMock(2, 101, 3, 1, '2026-02-20 00:00:00', '2026-02-22 00:00:00', null, 'active');
        $completedResearchMe = $this->createJobMock(3, 102, 4, 1, '2026-02-19 00:00:00', '2026-02-21 00:00:00', null, 'active');

        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([$runningJob, $completedResearchTe, $completedResearchMe]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([
                CachedCharacterSkill::SKILL_MASS_PRODUCTION => 5,
                CachedCharacterSkill::SKILL_LABORATORY_OPERATION => 5,
            ])
        );
        $this->typeNameResolver->method('findNames')->willReturn([100 => 'Ferox', 101 => 'BP TE', 102 => 'BP ME']);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->facilityNames->method('nameOf')->willReturn(null);

        $result = $this->service->getSlotStatus($this->user);

        // Only the running manufacturing job counts toward slot usage
        // Active jobs with past endDate are effectively completed and do not occupy slots
        $this->assertSame(1, $result['globalKpis']['manufacturing']['used']);
        $this->assertSame(0, $result['globalKpis']['science']['used']);

        // Only the running manufacturing job appears in the job list
        $this->assertCount(1, $result['characters'][0]['jobs']);
        $this->assertSame(1, $result['characters'][0]['jobs'][0]['jobId']);

        // Only the running job appears in the timeline
        $this->assertCount(1, $result['timeline']);
        $this->assertSame(1, $result['timeline'][0]['jobId']);
    }

    #[Group('issue-209')]
    public function testPausedManufacturingJobOccupiesASlotNextToAnActiveOne(): void
    {
        $char = $this->createCharacterMock(1001, 'Paused Builder', true);
        $this->characterRepository->method('findByUser')->willReturn([$char]);
        $pausedJob = $this->createJobMock(400, 34, 1, 10, '-1 day', '+30 days', null, 'paused');
        $activeJob = $this->createJobMock(401, 35, 1, 4, '-1 day', '+20 days', null, 'active');
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([$pausedJob, $activeJob]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 5])
        );
        $this->typeNameResolver->method('findNames')->willReturn([34 => 'Tritanium', 35 => 'Pyerite']);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->facilityNames->method('nameOf')->willReturn(null);

        $result = $this->service->getSlotStatus($this->user);

        $this->assertSame(2, $result['globalKpis']['manufacturing']['used']);
        $this->assertSame(2, $result['characters'][0]['slots']['manufacturing']['used']);
        $this->assertSame([401], array_column($result['timeline'], 'jobId'));
    }

    #[Group('issue-209')]
    public function testPausedManufacturingJobPastItsEndDateStillOccupiesASlot(): void
    {
        $char = $this->createCharacterMock(1002, 'Offline Structure Owner', true);
        $this->characterRepository->method('findByUser')->willReturn([$char]);
        $pausedJob = $this->createJobMock(402, 36, 1, 7, '-10 days', '-2 days', null, 'paused');
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([$pausedJob]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 5])
        );
        $this->typeNameResolver->method('findNames')->willReturn([36 => 'Mexallon']);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->facilityNames->method('nameOf')->willReturn(null);

        $result = $this->service->getSlotStatus($this->user);

        $this->assertSame(1, $result['globalKpis']['manufacturing']['used']);
        $this->assertSame(1, $result['characters'][0]['slots']['manufacturing']['used']);
        $this->assertSame([], $result['timeline']);
    }

    public function testSkillsMayBeStaleWhenUsedExceedsMax(): void
    {
        // 1 character with 5 active reaction jobs but no skills synced (max = 1 base)
        $char = $this->createCharacterMock(1001, 'Reactor', true);
        $this->characterRepository->method('findByUser')->willReturn([$char]);

        // 5 active reaction jobs (activity 9 = reaction)
        $jobs = [];
        for ($i = 1; $i <= 5; $i++) {
            $jobs[] = $this->createJobMock($i, 100 + $i, 9, 1, '2026-02-23 00:00:00', '2099-12-25 00:00:00');
        }

        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn($jobs);
        // No skills synced: empty array -> max = 1 (base) per category
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->typeNameResolver->method('findNames')->willReturn(
            array_combine(range(101, 105), array_map(fn ($i) => "Reaction $i", range(1, 5)))
        );
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->facilityNames->method('nameOf')->willReturn(null);

        $result = $this->service->getSlotStatus($this->user);

        // Skills are stale: 5 used > 1 max (base only)
        $this->assertTrue($result['skillsMayBeStale']);

        // Max should be adjusted to at least used so percent <= 100%
        $this->assertSame(5, $result['globalKpis']['reaction']['used']);
        $this->assertSame(5, $result['globalKpis']['reaction']['max']);
        $this->assertSame(100.0, $result['globalKpis']['reaction']['percent']);
    }

    public function testSkillsNotStaleWhenUsedWithinMax(): void
    {
        // 1 character with 3 manufacturing jobs and skills synced for 6 max
        $char = $this->createCharacterMock(1001, 'Industrialist', true);
        $this->characterRepository->method('findByUser')->willReturn([$char]);

        $jobs = [];
        for ($i = 1; $i <= 3; $i++) {
            $jobs[] = $this->createJobMock($i, 100 + $i, 1, 1, '2026-02-23 00:00:00', '2099-12-25 00:00:00');
        }

        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn($jobs);
        // Mass Production 5 -> max = 1 + 5 = 6
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 5])
        );
        $this->typeNameResolver->method('findNames')->willReturn(
            array_combine(range(101, 103), ['Ship A', 'Ship B', 'Ship C'])
        );
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->facilityNames->method('nameOf')->willReturn(null);

        $result = $this->service->getSlotStatus($this->user);

        // Skills are NOT stale: 3 used <= 6 max
        $this->assertFalse($result['skillsMayBeStale']);
        $this->assertSame(3, $result['globalKpis']['manufacturing']['used']);
        $this->assertSame(6, $result['globalKpis']['manufacturing']['max']);
        $this->assertSame(50.0, $result['globalKpis']['manufacturing']['percent']);
    }

    private const int MANUFACTURING_ACTIVITY_ID = 1;
    private const int RIFTER_BLUEPRINT_TYPE_ID = 1001;
    private const string RIFTER_BLUEPRINT_NAME = 'Rifter Blueprint';
    private const int RIFTER_TYPE_ID = 2001;

    #[Group('issue-115')]
    public function testJobOfAProductKnownToTheSdeKeepsItsSdeName(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(1001, 'Pilot', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(1, self::NITROGEN_FUEL_BLOCK_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 40, '2026-02-23 00:00:00', '2099-01-01 00:00:00'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->slotTrackerOnSdeKnowingOnlyNitrogenFuelBlock()->getSlotStatus($this->user);

        $this->assertSame([self::NITROGEN_FUEL_BLOCK_NAME], array_column($result['characters'][0]['jobs'], 'productTypeName'));
        $this->assertSame([self::NITROGEN_FUEL_BLOCK_NAME], array_column($result['timeline'], 'productTypeName'));
    }

    #[Group('issue-115')]
    public function testJobOfAProductMissingFromTheSdeHasAnUnknownNameWithUnchangedOrder(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(1001, 'Pilot', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(1, self::NITROGEN_FUEL_BLOCK_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 40, '2026-02-23 00:00:00', '2099-03-01 00:00:00'),
            $this->createJobMock(2, self::ROBOTICS_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 12, '2026-02-23 00:00:00', '2099-01-01 00:00:00'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 1]),
        );
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->slotTrackerOnSdeKnowingOnlyNitrogenFuelBlock()->getSlotStatus($this->user);

        $jobs = $result['characters'][0]['jobs'];
        $this->assertSame([2, 1], array_column($jobs, 'jobId'));
        $this->assertSame([self::ROBOTICS_TYPE_ID, self::NITROGEN_FUEL_BLOCK_TYPE_ID], array_column($jobs, 'productTypeId'));
        $this->assertSame([null, self::NITROGEN_FUEL_BLOCK_NAME], array_column($jobs, 'productTypeName'));
        $this->assertSame([12, 40], array_column($jobs, 'runs'));
        $this->assertSame([2, 1], array_column($result['timeline'], 'jobId'));
        $this->assertSame([null, self::NITROGEN_FUEL_BLOCK_NAME], array_column($result['timeline'], 'productTypeName'));
    }

    #[Group('issue-115')]
    public function testTimelineJobOfAProductMissingFromTheSdeExposesItsTypeId(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(1001, 'Pilot', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(1, self::NITROGEN_FUEL_BLOCK_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 40, '2026-02-23 00:00:00', '2099-03-01 00:00:00'),
            $this->createJobMock(2, self::ROBOTICS_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 12, '2026-02-23 00:00:00', '2099-01-01 00:00:00'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 1]),
        );
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->slotTrackerOnSdeKnowingOnlyNitrogenFuelBlock()->getSlotStatus($this->user);

        $this->assertSame([self::ROBOTICS_TYPE_ID, self::NITROGEN_FUEL_BLOCK_TYPE_ID], array_column($result['timeline'], 'productTypeId'));
        $this->assertSame([null, self::NITROGEN_FUEL_BLOCK_NAME], array_column($result['timeline'], 'productTypeName'));
        $this->assertSame([12, 40], array_column($result['timeline'], 'runs'));
    }

    #[Group('issue-115')]
    public function testFreeSlotSuggestionOfATypeMissingFromTheSdeKeepsTheNameStoredOnTheStockpileTarget(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(1001, 'Pilot', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->roboticsComponentTarget(100)]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([self::ROBOTICS_TYPE_ID => 25]));

        $result = $this->slotTrackerOnSdeKnowingOnlyNitrogenFuelBlock()->getSlotStatus($this->user);

        $this->assertSame([
            ['activityType' => 'manufacturing', 'count' => 1, 'suggestion' => ['typeId' => self::ROBOTICS_TYPE_ID, 'typeName' => 'Robotics', 'reason' => 'stockpile at 25%', 'project' => null, 'runs' => null, 'stockByStation' => []]],
            ['activityType' => 'reaction', 'count' => 1, 'suggestion' => null],
            ['activityType' => 'science', 'count' => 1, 'suggestion' => null],
        ], $result['characters'][0]['freeSlots']);
    }

    #[Group('issue-115')]
    public function testFreeSlotSuggestionOfATypeMissingFromTheSdeKeepsTheStoredNameWhileAJobProducesThatType(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(1001, 'Pilot', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(1, self::ROBOTICS_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 12, '2026-02-23 00:00:00', '2099-01-01 00:00:00'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 1]),
        );
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->roboticsComponentTarget(80)]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([self::ROBOTICS_TYPE_ID => 60]));

        $result = $this->slotTrackerOnSdeKnowingOnlyNitrogenFuelBlock()->getSlotStatus($this->user);

        $this->assertSame(
            ['activityType' => 'manufacturing', 'count' => 1, 'suggestion' => ['typeId' => self::ROBOTICS_TYPE_ID, 'typeName' => 'Robotics', 'reason' => 'stockpile at 75%', 'project' => null, 'runs' => null, 'stockByStation' => []]],
            $result['characters'][0]['freeSlots'][0],
        );
    }

    #[Group('issue-214')]
    public function testActiveMeResearchJobWithoutProductShowsItsBlueprintAsDisplayedType(): void
    {
        $character = $this->createCharacterMock(1001, 'Pilot', true);
        $meResearchJob = (new CachedIndustryJob())
            ->setCharacter($character)
            ->setJobId(501)
            ->setActivityId(4)
            ->setBlueprintTypeId(self::RIFTER_BLUEPRINT_TYPE_ID)
            ->setProductTypeId(null)
            ->setRuns(2)
            ->setCost(null)
            ->setStatus('active')
            ->setStartDate(new \DateTimeImmutable('2026-10-22 08:00:00'))
            ->setEndDate(new \DateTimeImmutable('2099-01-01 00:00:00'));
        $this->characterRepository->method('findByUser')->willReturn([$character]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([$meResearchJob]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->slotTrackerOnSdeKnowing([
            self::RIFTER_BLUEPRINT_TYPE_ID => self::RIFTER_BLUEPRINT_NAME,
            self::RIFTER_TYPE_ID => 'Rifter',
        ])->getSlotStatus($this->user);

        $this->assertSame(
            [[501, self::RIFTER_BLUEPRINT_TYPE_ID, self::RIFTER_BLUEPRINT_NAME, 'research_me', 2]],
            array_map(
                static fn (array $job): array => [$job['jobId'], $job['productTypeId'], $job['productTypeName'], $job['activityType'], $job['runs']],
                $result['characters'][0]['jobs'],
            ),
        );
        $this->assertSame(
            [[501, self::RIFTER_BLUEPRINT_TYPE_ID, self::RIFTER_BLUEPRINT_NAME]],
            array_map(
                static fn (array $job): array => [$job['jobId'], $job['productTypeId'], $job['productTypeName']],
                $result['timeline'],
            ),
        );
        $this->assertNull($meResearchJob->getProductTypeId());
    }

    #[Group('issue-539')]
    public function testJobMatchedToAVisibleProjectExposesTheProjectIdAndNameOnTheCharacterJobAndTheTimelineEntry(): void
    {
        $project = (new IndustryProject(new User()))->rename('Rifter batch');
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(1001, 'Pilot', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(11, self::RIFTER_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 3, '2026-02-23 00:00:00', '2099-01-01 00:00:00'),
            $this->createJobMock(12, self::ROBOTICS_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 5, '2026-02-23 00:00:00', '2099-02-01 00:00:00'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->projectJobMatchRepository
            ->expects($this->once())
            ->method('findVisibleProjectsByEsiJobIds')
            ->with($this->user, $this->callback(static function (array $esiJobIds): bool {
                sort($esiJobIds);

                return $esiJobIds === [11, 12];
            }))
            ->willReturn([11 => $project]);

        $result = $this->service->getSlotStatus($this->user);

        $expectedProject = ['id' => $project->getId()->toRfc4122(), 'name' => 'Rifter batch'];
        $jobs = $result['characters'][0]['jobs'];
        $this->assertSame([11, 12], array_column($jobs, 'jobId'));
        $this->assertSame($expectedProject, $jobs[0]['project']);
        $this->assertSame([11, 12], array_column($result['timeline'], 'jobId'));
        $this->assertSame($expectedProject, $result['timeline'][0]['project']);
    }

    #[Group('issue-539')]
    public function testJobWithoutAVisibleProjectMatchHasANullProjectOnTheCharacterJobAndTheTimelineEntry(): void
    {
        $project = (new IndustryProject(new User()))->rename('Rifter batch');
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(1001, 'Pilot', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(11, self::RIFTER_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 3, '2026-02-23 00:00:00', '2099-01-01 00:00:00'),
            $this->createJobMock(12, self::ROBOTICS_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 5, '2026-02-23 00:00:00', '2099-02-01 00:00:00'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->projectJobMatchRepository->method('findVisibleProjectsByEsiJobIds')->willReturn([11 => $project]);

        $result = $this->service->getSlotStatus($this->user);

        $unmatchedJob = $result['characters'][0]['jobs'][1];
        $this->assertSame(12, $unmatchedJob['jobId']);
        $this->assertArrayHasKey('project', $unmatchedJob);
        $this->assertNull($unmatchedJob['project']);
        $unmatchedTimelineJob = $result['timeline'][1];
        $this->assertSame(12, $unmatchedTimelineJob['jobId']);
        $this->assertArrayHasKey('project', $unmatchedTimelineJob);
        $this->assertNull($unmatchedTimelineJob['project']);
    }

    #[Group('issue-539')]
    public function testJobMatchedToAnUnnamedProjectExposesItsIdWithANullName(): void
    {
        $unnamedProject = new IndustryProject(new User());
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(1001, 'Pilot', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(11, self::RIFTER_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 3, '2026-02-23 00:00:00', '2099-01-01 00:00:00'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);
        $this->projectJobMatchRepository->method('findVisibleProjectsByEsiJobIds')->willReturn([11 => $unnamedProject]);

        $result = $this->service->getSlotStatus($this->user);

        $expectedProject = ['id' => $unnamedProject->getId()->toRfc4122(), 'name' => null];
        $this->assertSame($expectedProject, $result['characters'][0]['jobs'][0]['project']);
        $this->assertSame($expectedProject, $result['timeline'][0]['project']);
    }

    private const int AURORA_CHARACTER_ID = 3001;
    private const int BOREALIS_CHARACTER_ID = 3002;
    private const int CARINA_CHARACTER_ID = 3003;
    private const int DORADO_CHARACTER_ID = 3004;
    private const int ERIDANUS_CHARACTER_ID = 3005;
    private const int FORNAX_CHARACTER_ID = 3006;
    private const int REACTION_ACTIVITY_ID = 9;
    private const string RIFTER_WAVE_PROJECT_ID = '01970000-0000-7000-8000-000000001207';

    #[Group('issue-218')]
    public function testCharacterWithUnknownSkillsHasUnknownMaxSlotsAndNoFreeSlotDespiteAStockpileTargetBelowTarget(): void
    {
        $this->givenCharacters([$this->auroraWithUnknownSkills()]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->runningJob(701, 11_001, self::MANUFACTURING_ACTIVITY_ID, 'now'),
        ]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->roboticsComponentTarget(100)]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([self::ROBOTICS_TYPE_ID => 25]));

        $aurora = $this->service->getSlotStatus($this->user)['characters'][0];

        $this->assertSame([
            'manufacturing' => ['used' => 1, 'max' => null],
            'reaction' => ['used' => 0, 'max' => null],
            'science' => ['used' => 0, 'max' => null],
        ], $aurora['slots']);
        $this->assertTrue($aurora['skillsUnknown']);
        $this->assertSame([], $aurora['freeSlots']);
    }

    #[Group('issue-218')]
    public function testSyncedCharacterWithoutReactionSkillHasMaxSlotsFromItsCachedSkillLevels(): void
    {
        $this->givenCharacters([$this->borealisWithKnownSkills()]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn($this->borealisThreeManufacturingJobs());
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $borealis = $this->service->getSlotStatus($this->user)['characters'][0];

        $this->assertSame([
            'manufacturing' => ['used' => 3, 'max' => 7],
            'reaction' => ['used' => 0, 'max' => 1],
            'science' => ['used' => 0, 'max' => 4],
        ], $borealis['slots']);
        $this->assertFalse($borealis['skillsUnknown']);
    }

    #[Group('issue-218')]
    public function testGlobalKpisSumOnlyCharactersWithKnownSkillsAndCountCharactersWithUnknownSkills(): void
    {
        $this->givenCharacters([$this->auroraWithUnknownSkills(), $this->borealisWithKnownSkills()]);
        $this->jobRepository->method('findActiveJobsByCharacter')
            ->willReturnCallback(fn (Character $character): array => match ($character->getEveCharacterId()) {
                self::AURORA_CHARACTER_ID => [$this->runningJob(701, 11_001, self::MANUFACTURING_ACTIVITY_ID, 'now')],
                default => $this->borealisThreeManufacturingJobs(),
            });
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->service->getSlotStatus($this->user);

        $this->assertSame([
            'manufacturing' => ['used' => 3, 'max' => 7, 'percent' => 42.9],
            'reaction' => ['used' => 0, 'max' => 1, 'percent' => 0.0],
            'science' => ['used' => 0, 'max' => 4, 'percent' => 0.0],
        ], $result['globalKpis']);
        $this->assertSame(1, $result['unknownSkillsCharacterCount']);
        $this->assertTrue($result['skillsMayBeStale']);
    }

    #[Group('issue-218')]
    public function testSkillsAreNotFlaggedAsMaybeStaleWhenEveryCharacterHasKnownSkillsWithinMax(): void
    {
        $this->givenCharacters([$this->borealisWithKnownSkills()]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn($this->borealisThreeManufacturingJobs());
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->service->getSlotStatus($this->user);

        $this->assertSame(['used' => 3, 'max' => 7, 'percent' => 42.9], $result['globalKpis']['manufacturing']);
        $this->assertSame(0, $result['unknownSkillsCharacterCount']);
        $this->assertFalse($result['skillsMayBeStale']);
    }

    #[Group('issue-218')]
    public function testJobsOfACharacterWithInvalidAuthorizationAreStaleEvenWhenCachedFiveMinutesAgo(): void
    {
        $this->givenCharacters([$this->createCharacterMock(self::CARINA_CHARACTER_ID, 'Carina', true, authValid: false)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->runningJob(731, 11_031, self::MANUFACTURING_ACTIVITY_ID, '-5 minutes'),
        ]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $this->assertTrue($this->service->getSlotStatus($this->user)['characters'][0]['jobsStale']);
    }

    #[Group('issue-218')]
    public function testJobsAreStaleWhenTheMostRecentlyCachedRunningJobIsSixtyOneMinutesOld(): void
    {
        $this->givenCharacters([$this->createCharacterMock(self::DORADO_CHARACTER_ID, 'Dorado', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->runningJob(741, 11_041, self::REACTION_ACTIVITY_ID, '-61 minutes'),
        ]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $this->assertTrue($this->service->getSlotStatus($this->user)['characters'][0]['jobsStale']);
    }

    #[Group('issue-218')]
    public function testJobsAreNotStaleWhenTheMostRecentlyCachedRunningJobIsFiftyNineMinutesOldDespiteAnOlderOne(): void
    {
        $this->givenCharacters([$this->createCharacterMock(self::ERIDANUS_CHARACTER_ID, 'Eridanus', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->runningJob(751, 11_051, self::MANUFACTURING_ACTIVITY_ID, '-3 hours'),
            $this->runningJob(752, 11_052, self::REACTION_ACTIVITY_ID, '-59 minutes'),
        ]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $this->assertFalse($this->service->getSlotStatus($this->user)['characters'][0]['jobsStale']);
    }

    #[Group('issue-218')]
    public function testJobsAreNotStaleForACharacterWithValidAuthorizationAndNoRunningJob(): void
    {
        $this->givenCharacters([$this->createCharacterMock(self::FORNAX_CHARACTER_ID, 'Fornax', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $this->assertFalse($this->service->getSlotStatus($this->user)['characters'][0]['jobsStale']);
    }

    #[Group('issue-572')]
    public function testJobsSyncedAtIsTheOldestOfTheMostRecentJobCachingOfEachCharacter(): void
    {
        $this->givenCharacters([
            $this->createCharacterMock(self::DORADO_CHARACTER_ID, 'Dorado', true),
            $this->createCharacterMock(self::ERIDANUS_CHARACTER_ID, 'Eridanus', false),
        ]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturnCallback(
            fn (Character $character): array => $character->getEveCharacterId() === self::DORADO_CHARACTER_ID
                ? [
                    $this->runningJob(761, 11_061, self::MANUFACTURING_ACTIVITY_ID, '2026-11-10T07:00:00+00:00'),
                    $this->runningJob(762, 11_062, self::REACTION_ACTIVITY_ID, '2026-11-10T09:30:00+00:00'),
                ]
                : [$this->runningJob(763, 11_063, self::MANUFACTURING_ACTIVITY_ID, '2026-11-10T08:15:00+00:00')],
        );
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $this->assertSame('2026-11-10T08:15:00+00:00', $this->service->getSlotStatus($this->user)['jobsSyncedAt']);
    }

    #[Group('issue-572')]
    public function testJobsSyncedAtIgnoresACharacterWithoutAnyCachedJob(): void
    {
        $this->givenCharacters([
            $this->createCharacterMock(self::DORADO_CHARACTER_ID, 'Dorado', true),
            $this->createCharacterMock(self::FORNAX_CHARACTER_ID, 'Fornax', false),
        ]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturnCallback(
            fn (Character $character): array => $character->getEveCharacterId() === self::DORADO_CHARACTER_ID
                ? [$this->runningJob(771, 11_071, self::MANUFACTURING_ACTIVITY_ID, '2026-11-10T09:45:00+00:00')]
                : [],
        );
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $this->assertSame('2026-11-10T09:45:00+00:00', $this->service->getSlotStatus($this->user)['jobsSyncedAt']);
    }

    #[Group('issue-572')]
    public function testJobsSyncedAtIsUnknownWhenNoCharacterHasACachedJob(): void
    {
        $this->givenCharacters([$this->createCharacterMock(self::FORNAX_CHARACTER_ID, 'Fornax', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $this->assertNull($this->service->getSlotStatus($this->user)['jobsSyncedAt']);
    }

    public function testAJobPastItsEndDateAtTheHeadOfTheListStopsNeitherTheSlotCountNorTheJobList(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(2_118_004, 'Vel Tarsen', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(31, 34, self::MANUFACTURING_ACTIVITY_ID, 6, '-3 days', '-2 hours'),
            $this->createJobMock(32, 35, self::MANUFACTURING_ACTIVITY_ID, 9, '2026-10-20T06:15:00+00:00', '+5 days'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 3]),
        );
        $this->typeNameResolver->method('findNames')->willReturn([34 => 'Tritanium', 35 => 'Pyerite']);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->service->getSlotStatus($this->user);

        $this->assertSame(1, $result['globalKpis']['manufacturing']['used']);
        $this->assertSame([32], array_column($result['characters'][0]['jobs'], 'jobId'));
        $this->assertSame('2026-10-20T06:15:00+00:00', $result['characters'][0]['jobs'][0]['startDate']);
        $this->assertSame(2_118_004, $result['characters'][0]['characterId']);
        $this->assertSame([['jobId' => 32, 'characterName' => 'Vel Tarsen']], array_map(
            static fn (array $timelineJob): array => ['jobId' => $timelineJob['jobId'], 'characterName' => $timelineJob['characterName']],
            $result['timeline'],
        ));
    }

    public function testEveryManufacturingSlotUsedExactlyIsNotStaleAndLeavesOnlyTheReactionAndScienceSlotsFree(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(2_118_005, 'Ilsa Morrow', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(41, 34, self::MANUFACTURING_ACTIVITY_ID, 2, '-1 day', '+1 day'),
            $this->createJobMock(42, 35, self::MANUFACTURING_ACTIVITY_ID, 3, '-1 day', '+2 days'),
            $this->createJobMock(43, 36, self::MANUFACTURING_ACTIVITY_ID, 4, '-1 day', '+3 days'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 2]),
        );
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->service->getSlotStatus($this->user);

        $this->assertFalse($result['skillsMayBeStale']);
        $this->assertSame(['used' => 3, 'max' => 3, 'percent' => 100.0], $result['globalKpis']['manufacturing']);
        $this->assertSame([
            ['activityType' => 'reaction', 'count' => 1, 'suggestion' => null],
            ['activityType' => 'science', 'count' => 1, 'suggestion' => null],
        ], $result['characters'][0]['freeSlots']);
    }

    public function testManufacturingSlotsUsedBeyondTheMaximumFlagTheSkillsAsMaybeStaleAndLeaveNoFreeManufacturingSlot(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(2_118_006, 'Oren Vask', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(51, 34, self::MANUFACTURING_ACTIVITY_ID, 5, '-1 day', '+1 day'),
            $this->createJobMock(52, 35, self::MANUFACTURING_ACTIVITY_ID, 7, '-1 day', '+2 days'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->service->getSlotStatus($this->user);

        $this->assertTrue($result['skillsMayBeStale']);
        $this->assertSame(['used' => 2, 'max' => 2, 'percent' => 100.0], $result['globalKpis']['manufacturing']);
        $this->assertSame(['reaction', 'science'], array_column($result['characters'][0]['freeSlots'], 'activityType'));
    }

    public function testGlobalSlotPercentOfAUserWithoutCharacterIsZero(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([]);

        $result = $this->service->getSlotStatus($this->user);

        $this->assertSame([0.0, 0.0, 0.0], array_column($result['globalKpis'], 'percent'));
    }

    public function testProgressIsRoundedToOneDecimal(): void
    {
        $start = new \DateTimeImmutable('2026-10-24 09:00:00');
        $end = new \DateTimeImmutable('2026-10-24 12:00:00');

        $this->assertSame(33.3, SlotTrackerService::calculateProgress($start, $end, new \DateTimeImmutable('2026-10-24 10:00:00')));
        $this->assertSame(66.7, SlotTrackerService::calculateProgress($start, $end, new \DateTimeImmutable('2026-10-24 11:00:00')));
    }

    public function testFreeSlotSuggestionSkipsTargetsOfAnotherStageAndCountsATargetWithoutStockAtZero(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stockpileTargetRepository->method('findByUser')->willReturn([
            $this->stockpileTarget(16673, 'Fernite Carbide', 4, 'intermediate'),
            $this->stockpileTarget(11399, 'Morphite', 8, 'component'),
        ]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([11399 => 5]));

        $freeSlots = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'];

        $this->assertSame(['typeId' => 11399, 'typeName' => 'Morphite', 'reason' => 'stockpile at 63%', 'project' => null, 'runs' => null, 'stockByStation' => []], $freeSlots[0]['suggestion']);
        $this->assertSame(['typeId' => 16673, 'typeName' => 'Fernite Carbide', 'reason' => 'stockpile at 0%', 'project' => null, 'runs' => null, 'stockByStation' => []], $freeSlots[1]['suggestion']);
    }

    public function testFreeSlotSuggestionSkipsFullTargetsAndKeepsTheFirstOfTwoTargetsWithTheSameLowestCoverage(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stockpileTargetRepository->method('findByUser')->willReturn([
            $this->stockpileTarget(3828, 'Construction Blocks', 0, 'component'),
            $this->stockpileTarget(587, 'Rifter', 40, 'final_product'),
            $this->stockpileTarget(11530, 'Plasma Thruster', 30, 'component'),
            $this->stockpileTarget(11531, 'Fusion Thruster', 60, 'component'),
        ]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([587 => 40, 11530 => 10, 11531 => 20]));

        $freeSlots = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'];

        $this->assertSame([
            ['activityType' => 'manufacturing', 'count' => 1, 'suggestion' => ['typeId' => 11530, 'typeName' => 'Plasma Thruster', 'reason' => 'stockpile at 33%', 'project' => null, 'runs' => null, 'stockByStation' => []]],
            ['activityType' => 'reaction', 'count' => 1, 'suggestion' => null],
            ['activityType' => 'science', 'count' => 1, 'suggestion' => null],
        ], $freeSlots);
    }

    public function testFreeSlotSuggestionNamesTheTargetWithItsSdeNameRatherThanTheStoredOne(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(2_118_008, 'Kel Anvar', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(61, self::ROBOTICS_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 3, '-1 day', '+4 days'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn(
            $this->buildSkillMap([CachedCharacterSkill::SKILL_MASS_PRODUCTION => 1]),
        );
        $this->typeNameResolver->method('findNames')->willReturn([self::ROBOTICS_TYPE_ID => 'Robotics']);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->stockpileTarget(self::ROBOTICS_TYPE_ID, 'Robotic Assembly', 50, 'component')]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([self::ROBOTICS_TYPE_ID => 7]));

        $this->assertSame(
            ['typeId' => self::ROBOTICS_TYPE_ID, 'typeName' => 'Robotics', 'reason' => 'stockpile at 14%', 'project' => null, 'runs' => null, 'stockByStation' => []],
            $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'][0]['suggestion'],
        );
    }

    #[Group('issue-1168')]
    public function testStockpileSuggestionListsThePersonalStockOfItsTypeByStation(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->stockpileTarget(11530, 'Plasma Thruster', 40, 'component')]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn([
            11530 => ['total' => 16, 'locations' => [
                ['locationId' => 60_003_760, 'locationName' => 'Jita IV - Moon 4', 'systemName' => 'Jita', 'quantity' => 10],
                ['locationId' => 1_035_466_617_946, 'locationName' => 'Ishtar Keepstar', 'systemName' => null, 'quantity' => 6],
            ]],
            587 => ['total' => 3, 'locations' => [
                ['locationId' => 60_003_760, 'locationName' => 'Jita IV - Moon 4', 'systemName' => 'Jita', 'quantity' => 3],
            ]],
        ]);

        $suggestion = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'][0]['suggestion'];

        $this->assertSame('stockpile at 40%', $suggestion['reason']);
        $this->assertSame([
            ['locationId' => 60_003_760, 'locationName' => 'Jita IV - Moon 4', 'systemName' => 'Jita', 'quantity' => 10],
            ['locationId' => 1_035_466_617_946, 'locationName' => 'Ishtar Keepstar', 'systemName' => null, 'quantity' => 6],
        ], $suggestion['stockByStation']);
    }

    #[Group('issue-1168')]
    public function testStockpileSuggestionOfATypeWithoutStockHasNoStation(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->stockpileTarget(11530, 'Plasma Thruster', 40, 'component')]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn([]);

        $suggestion = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'][0]['suggestion'];

        $this->assertSame('stockpile at 0%', $suggestion['reason']);
        $this->assertSame([], $suggestion['stockByStation']);
    }

    #[Group('issue-1168')]
    public function testStockpileCoverageStaysComputedOnTheTotalWhateverTheStationsHold(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stockpileTargetRepository->method('findByUser')->willReturn([
            $this->stockpileTarget(11530, 'Plasma Thruster', 40, 'component'),
            $this->stockpileTarget(11531, 'Fusion Thruster', 40, 'component'),
        ]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn([
            11530 => ['total' => 30, 'locations' => [
                ['locationId' => 1, 'locationName' => 'Station A', 'systemName' => 'Alpha', 'quantity' => 10],
                ['locationId' => 2, 'locationName' => 'Station B', 'systemName' => 'Beta', 'quantity' => 10],
                ['locationId' => 3, 'locationName' => 'Station C', 'systemName' => 'Gamma', 'quantity' => 10],
            ]],
            11531 => ['total' => 20, 'locations' => [
                ['locationId' => 1, 'locationName' => 'Station A', 'systemName' => 'Alpha', 'quantity' => 20],
            ]],
        ]);

        $suggestion = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'][0]['suggestion'];

        $this->assertSame(11531, $suggestion['typeId']);
        $this->assertSame('stockpile at 50%', $suggestion['reason']);
        $this->assertSame([['locationId' => 1, 'locationName' => 'Station A', 'systemName' => 'Alpha', 'quantity' => 20]], $suggestion['stockByStation']);
    }

    #[Group('issue-1168')]
    public function testStepToLaunchSuggestionCarriesNoStockByStation(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stepsToLaunch = [$this->stepToLaunch('manufacturing', 'Rifter Hull', 1_207_101, 4)];

        $suggestion = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'][0]['suggestion'];

        $this->assertArrayNotHasKey('stockByStation', $suggestion);
    }

    #[Group('issue-1207')]
    public function testFreeSlotSuggestionIsTheFirstStepToLaunchOfTheSlotCategory(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stepsToLaunch = [
            $this->stepToLaunch('manufacturing', 'Rifter Hull', 1_207_101, 4),
            $this->stepToLaunch('manufacturing', 'Maelstrom Hull', 1_207_102, 9),
        ];

        $freeSlots = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'];

        $this->assertSame([
            ['activityType' => 'manufacturing', 'count' => 1, 'suggestion' => ['typeId' => 1_207_101, 'typeName' => 'Rifter Hull', 'reason' => null, 'project' => ['id' => self::RIFTER_WAVE_PROJECT_ID, 'name' => 'Rifter wave'], 'runs' => 4]],
            ['activityType' => 'reaction', 'count' => 1, 'suggestion' => null],
            ['activityType' => 'science', 'count' => 1, 'suggestion' => null],
        ], $freeSlots);
    }

    #[Group('issue-1207')]
    public function testEachSlotCategoryReceivesTheFirstStepToLaunchOfItsOwnCategory(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stepsToLaunch = [
            $this->stepToLaunch('science', 'Rifter Blueprint', 1_207_103, 20),
            $this->stepToLaunch('reaction', 'Helium Fuel Block', 1_207_104, 3),
            $this->stepToLaunch('manufacturing', 'Rifter Hull', 1_207_101, 4),
        ];

        $freeSlots = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'];

        $this->assertSame(
            ['manufacturing', 'reaction', 'science'],
            array_column($freeSlots, 'activityType'),
        );
        $this->assertSame([1_207_101, 1_207_104, 1_207_103], array_column(array_column($freeSlots, 'suggestion'), 'typeId'));
        $this->assertSame([4, 3, 20], array_column(array_column($freeSlots, 'suggestion'), 'runs'));
        $this->assertSame([null, null, null], array_column(array_column($freeSlots, 'suggestion'), 'reason'));
    }

    #[Group('issue-1207')]
    public function testStepToLaunchComesBeforeTheStockpileTargetOfTheSameCategory(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stepsToLaunch = [$this->stepToLaunch('manufacturing', 'Rifter Hull', 1_207_101, 4)];
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->stockpileTarget(587, 'Rifter', 40, 'final_product')]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([587 => 4]));

        $freeSlots = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'];

        $this->assertSame(
            ['typeId' => 1_207_101, 'typeName' => 'Rifter Hull', 'reason' => null, 'project' => ['id' => self::RIFTER_WAVE_PROJECT_ID, 'name' => 'Rifter wave'], 'runs' => 4],
            $freeSlots[0]['suggestion'],
        );
        $this->assertSame(
            ['typeId' => 587, 'typeName' => 'Rifter', 'reason' => 'stockpile at 10%', 'project' => null, 'runs' => null, 'stockByStation' => []],
            $freeSlots[2]['suggestion'],
        );
    }

    #[Group('issue-2041')]
    public function testOneSlotReadSearchesTheProjectsOnceAndReadsThePersonalStockOnceWhateverTheNumberOfCharacters(): void
    {
        $this->givenCharacters([$this->createCharacterMock(2_118_007, 'Tamsin Rook', true), $this->createCharacterMock(2_118_008, 'Ossian Vale', false)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([]);
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->stockpileTarget(587, 'Rifter', 40, 'final_product')]);
        $this->assetRepository->expects($this->once())->method('getQuantitiesByUserWithLocations')->willReturn([]);

        $this->service->getSlotStatus($this->user);

        $this->assertSame(1, $this->stepReadCount);
    }

    #[Group('issue-1207')]
    public function testStockpileTargetIsTheFallbackWhenNoStepIsToLaunch(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->stockpileTarget(587, 'Rifter', 40, 'final_product')]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([587 => 4]));

        $freeSlots = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'];

        $this->assertSame(
            ['typeId' => 587, 'typeName' => 'Rifter', 'reason' => 'stockpile at 10%', 'project' => null, 'runs' => null, 'stockByStation' => []],
            $freeSlots[0]['suggestion'],
        );
    }

    #[Group('issue-1207')]
    public function testFreeSlotsHaveNoSuggestionWithoutAnyStepToLaunchNorStockpileTarget(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();

        $freeSlots = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'];

        $this->assertSame([null, null, null], array_column($freeSlots, 'suggestion'));
    }

    #[Group('issue-1207')]
    public function testStepToLaunchIsNotSuggestedWhenTheCharacterHasNoFreeSlotOfItsCategory(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(2_118_009, 'Isha Venn', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(62, self::ROBOTICS_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 3, '-1 day', '+4 days'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->stepsToLaunch = [$this->stepToLaunch('manufacturing', 'Rifter Hull', 1_207_101, 4)];

        $freeSlots = $this->service->getSlotStatus($this->user)['characters'][0]['freeSlots'];

        $this->assertSame([
            ['activityType' => 'reaction', 'count' => 1, 'suggestion' => null],
            ['activityType' => 'science', 'count' => 1, 'suggestion' => null],
        ], $freeSlots);
    }

    #[Group('issue-1207')]
    public function testStepsToLaunchAreNotReadWhenNoCharacterHasAFreeSlot(): void
    {
        $this->givenCharacters([$this->auroraWithUnknownSkills()]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([]);
        $this->stepsToLaunch = [$this->stepToLaunch('manufacturing', 'Rifter Hull', 1_207_101, 4)];

        $aurora = $this->service->getSlotStatus($this->user)['characters'][0];

        $this->assertSame([], $aurora['freeSlots']);
        $this->assertSame(0, $this->stepReadCount);
    }

    #[Group('issue-1207')]
    public function testTwoCharactersWithAFreeSlotOfTheSameCategoryBothReceiveTheFirstStepAndStepsAreReadOnce(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([
            $this->createCharacterMock(2_118_010, 'Tamsin Rook', true),
            $this->createCharacterMock(2_118_011, 'Kel Anvar', false),
        ]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
        $this->stepsToLaunch = [$this->stepToLaunch('manufacturing', 'Rifter Hull', 1_207_101, 4)];

        $characters = $this->service->getSlotStatus($this->user)['characters'];

        $this->assertSame([1_207_101], array_column(array_column($characters[0]['freeSlots'], 'suggestion'), 'typeId'));
        $this->assertSame([1_207_101], array_column(array_column($characters[1]['freeSlots'], 'suggestion'), 'typeId'));
        $this->assertSame(1, $this->stepReadCount);
    }

    #[Group('issue-2041')]
    public function testHangarIsNotReadWhenAProjectStepCoversEveryFreeCategory(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stepsToLaunch = [
            $this->stepToLaunch('manufacturing', 'Rifter Hull', 1_207_101, 4),
            $this->stepToLaunch('reaction', 'Helium Fuel Block', 1_207_104, 3),
            $this->stepToLaunch('science', 'Rifter Blueprint', 1_207_103, 20),
        ];
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->stockpileTarget(587, 'Rifter', 40, 'final_product')]);
        $this->assetRepository->expects($this->never())->method('getAggregatedQuantitiesByUser');
        $this->assetRepository->expects($this->never())->method('getQuantitiesByUserWithLocations');

        $status = $this->service->getSlotStatus($this->user);

        $this->assertNotNull($status['assetsReadState']);
    }

    #[Group('issue-2041')]
    public function testHangarIsNotReadWhenNoTargetCanSuggestForTheUncoveredCategories(): void
    {
        $this->givenOnePilotWithoutJobNorSkill();
        $this->stepsToLaunch = [
            $this->stepToLaunch('manufacturing', 'Rifter Hull', 1_207_101, 4),
            $this->stepToLaunch('science', 'Rifter Blueprint', 1_207_103, 20),
        ];
        $this->stockpileTargetRepository->method('findByUser')->willReturn([$this->stockpileTarget(587, 'Rifter', 40, 'final_product')]);
        $this->assetRepository->expects($this->never())->method('getAggregatedQuantitiesByUser');

        $this->service->getSlotStatus($this->user);
    }

    #[Group('issue-2041')]
    public function testOnlyTheFreeCategoriesOfAllCharactersAreAskedOfTheProjects(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(2_118_009, 'Isha Venn', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([
            $this->createJobMock(62, self::ROBOTICS_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 3, '-1 day', '+4 days'),
        ]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);

        $this->service->getSlotStatus($this->user);

        $this->assertSame(['reaction', 'science'], $this->requestedSlotCategories);
    }

    #[Group('issue-2041')]
    public function testFreeCategoriesOfEveryCharacterAreAskedOnceEach(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([
            $this->createCharacterMock(2_118_012, 'Isha Venn', true),
            $this->createCharacterMock(2_118_013, 'Kel Anvar', false),
            $this->createCharacterMock(2_118_014, 'Oren Pike', false),
        ]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturnCallback(fn (Character $character): array => 2_118_014 === $character->getEveCharacterId()
            ? [$this->createJobMock(63, self::ROBOTICS_TYPE_ID, self::REACTION_ACTIVITY_ID, 3, '-1 day', '+4 days')]
            : [$this->createJobMock(62, self::ROBOTICS_TYPE_ID, self::MANUFACTURING_ACTIVITY_ID, 3, '-1 day', '+4 days')]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);

        $this->service->getSlotStatus($this->user);

        $this->assertSame(['reaction', 'science', 'manufacturing'], $this->requestedSlotCategories);
    }

    private function stepToLaunch(string $slotCategory, string $typeName, int $typeId, int $runs): StepToLaunch
    {
        return new StepToLaunch($slotCategory, self::RIFTER_WAVE_PROJECT_ID, 'Rifter wave', $typeId, $typeName, $runs);
    }

    private function givenOnePilotWithoutJobNorSkill(): void
    {
        $this->characterRepository->method('findByUser')->willReturn([$this->createCharacterMock(2_118_007, 'Tamsin Rook', true)]);
        $this->jobRepository->method('findActiveJobsByCharacter')->willReturn([]);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturn([]);
    }

    private function stockpileTarget(int $typeId, string $typeName, int $targetQuantity, string $stage): IndustryStockpileTarget
    {
        return (new IndustryStockpileTarget())
            ->setTypeId($typeId)
            ->setTypeName($typeName)
            ->setTargetQuantity($targetQuantity)
            ->setStage($stage);
    }

    private function givenCharacters(array $characters): void
    {
        $this->characterRepository->method('findByUser')->willReturn($characters);
        $this->skillRepository->method('findSlotSkillsForCharacter')->willReturnCallback(
            fn (Character $character): array => $character->getEveCharacterId() === self::BOREALIS_CHARACTER_ID
                ? $this->buildSkillMap([
                    CachedCharacterSkill::SKILL_MASS_PRODUCTION => 4,
                    CachedCharacterSkill::SKILL_ADVANCED_MASS_PRODUCTION => 2,
                    CachedCharacterSkill::SKILL_LABORATORY_OPERATION => 3,
                ])
                : [],
        );
    }

    private function auroraWithUnknownSkills(): Character&MockObject
    {
        $this->characterIdsWithoutCachedSkills[] = self::AURORA_CHARACTER_ID;

        return $this->createCharacterMock(self::AURORA_CHARACTER_ID, 'Aurora', true);
    }

    private function borealisWithKnownSkills(): Character&MockObject
    {
        return $this->createCharacterMock(self::BOREALIS_CHARACTER_ID, 'Borealis', false);
    }

    private function borealisThreeManufacturingJobs(): array
    {
        return [
            $this->runningJob(711, 11_011, self::MANUFACTURING_ACTIVITY_ID, 'now'),
            $this->runningJob(712, 11_012, self::MANUFACTURING_ACTIVITY_ID, 'now'),
            $this->runningJob(713, 11_013, self::MANUFACTURING_ACTIVITY_ID, 'now'),
        ];
    }

    private function runningJob(int $jobId, int $productTypeId, int $activityId, string $cachedAt): CachedIndustryJob&MockObject
    {
        return $this->createJobMock($jobId, $productTypeId, $activityId, $jobId - 700, '2026-10-22 08:00:00', '2099-01-01 00:00:00', cachedAt: $cachedAt);
    }

    private function roboticsComponentTarget(int $targetQuantity): IndustryStockpileTarget
    {
        return (new IndustryStockpileTarget())
            ->setTypeId(self::ROBOTICS_TYPE_ID)
            ->setTypeName('Robotics')
            ->setTargetQuantity($targetQuantity)
            ->setStage('component');
    }

    private function slotTrackerOnSdeKnowing(array $typeNamesByTypeId): SlotTrackerService
    {
        return new SlotTrackerService(
            $this->characterRepository,
            $this->jobRepository,
            $this->skillRepository,
            $this->facilityNames,
            new TypeNameResolver($this->sdeTypeRepositoryKnowing($typeNamesByTypeId)),
            $this->stockpileTargetRepository,
            $this->personalStockReaderOn($this->assetRepository),
            $this->projectJobMatchRepository,
            $this->openProjectSteps,
        );
    }

    private function slotTrackerOnSdeKnowingOnlyNitrogenFuelBlock(): SlotTrackerService
    {
        return new SlotTrackerService(
            $this->characterRepository,
            $this->jobRepository,
            $this->skillRepository,
            $this->facilityNames,
            new TypeNameResolver($this->sdeTypeRepositoryKnowingOnlyNitrogenFuelBlock()),
            $this->stockpileTargetRepository,
            $this->personalStockReaderOn($this->assetRepository),
            $this->projectJobMatchRepository,
            $this->openProjectSteps,
        );
    }

    /**
     * Build a mock skill map indexed by skill ID.
     *
     * @param array<int, int> $skillLevels skillId => level
     * @return array<int, CachedCharacterSkill&MockObject>
     */
    private function buildSkillMap(array $skillLevels): array
    {
        $map = [];
        foreach ($skillLevels as $skillId => $level) {
            $skill = $this->createMock(CachedCharacterSkill::class);
            $skill->method('getSkillId')->willReturn($skillId);
            $skill->method('getLevel')->willReturn($level);
            $map[$skillId] = $skill;
        }

        return $map;
    }

    private function createCharacterMock(int $eveCharacterId, string $name, bool $isMain, bool $authValid = true): Character&MockObject
    {
        $character = $this->createMock(Character::class);
        $character->method('getEveCharacterId')->willReturn($eveCharacterId);
        $character->method('getName')->willReturn($name);
        $character->method('isMain')->willReturn($isMain);
        $character->method('isAuthValid')->willReturn($authValid);

        return $character;
    }

    private function createJobMock(
        int $jobId,
        int $productTypeId,
        int $activityId,
        int $runs,
        string $startDate,
        string $endDate,
        ?int $stationId = null,
        string $status = 'active',
        string $cachedAt = 'now',
    ): CachedIndustryJob&MockObject {
        $job = $this->createMock(CachedIndustryJob::class);
        $job->method('getJobId')->willReturn($jobId);
        $job->method('getProductTypeId')->willReturn($productTypeId);
        $job->method('getDisplayedTypeId')->willReturn($productTypeId);
        $job->method('getActivityId')->willReturn($activityId);
        $job->method('getRuns')->willReturn($runs);
        $job->method('getStartDate')->willReturn(new \DateTimeImmutable($startDate));
        $job->method('getEndDate')->willReturn(new \DateTimeImmutable($endDate));
        $job->method('getStationId')->willReturn($stationId);
        $job->method('getStatus')->willReturn($status);
        $job->method('getCachedAt')->willReturn(new \DateTimeImmutable($cachedAt));

        return $job;
    }

    public function testUsedSlotsCountEveryJobThatStillHoldsASlotByCategory(): void
    {
        $now = new \DateTimeImmutable();
        $held = fn (int $activityId, string $status, string $endsAt): CachedIndustryJob => (new CachedIndustryJob())
            ->setActivityId($activityId)
            ->setStatus($status)
            ->setEndDate(new \DateTimeImmutable($endsAt));

        $used = SlotTrackerService::usedSlotsOf([
            $held(1, 'active', '+1 hour'),
            $held(1, 'active', '-1 hour'),
            $held(9, 'ready', '-1 hour'),
            $held(4, 'paused', '+1 hour'),
            $held(8, 'active', '+2 hours'),
            $held(999, 'active', '+2 hours'),
        ], $now);

        self::assertSame(['manufacturing' => 1, 'reaction' => 1, 'science' => 2], $used);
    }
}
