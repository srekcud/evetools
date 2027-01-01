<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedCharacterSkill;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Industry\Application\PlannedJobTimeModifier;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\HeldSlot;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\CharacterRepository;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivitySkillRepository;
use App\Service\Industry\Project\ProjectPlanningInputLoader;
use App\Tests\Unit\Industry\Application\Double\InMemoryResearchBaseTimes;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectPlanningInputLoader::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2213')]
final class ProjectPlanningInputLoaderHeldSlotsTest extends TestCase
{
    private const string OWNER_ID = '01890a5d-ac96-774b-bcce-b302099a8057';
    private const int ACTIVITY_MANUFACTURING = 1;
    private const int ACTIVITY_COPYING = 5;
    private const int ACTIVITY_REACTION = 11;
    private const int ACTIVITY_UNKNOWN = 99;

    public function testRunningJobsHoldASlotOfTheirPoolUntilTheirEnd(): void
    {
        $heldSlots = $this->loadHeldSlotsOf([
            $this->job(self::ACTIVITY_MANUFACTURING, CachedIndustryJob::STATUS_ACTIVE, '2026-01-01T01:00:00+00:00', '2026-01-01T10:00:00+00:00'),
            $this->job(self::ACTIVITY_REACTION, CachedIndustryJob::STATUS_PAUSED, '2026-01-01T02:00:00+00:00', '2026-01-01T11:00:00+00:00'),
            $this->job(self::ACTIVITY_COPYING, CachedIndustryJob::STATUS_READY, '2026-01-01T03:00:00+00:00', '2026-01-01T12:00:00+00:00'),
        ]);

        self::assertEquals([
            new HeldSlot(ActivityKind::Manufacturing, new \DateTimeImmutable('2026-01-01T01:00:00+00:00'), new \DateTimeImmutable('2026-01-01T10:00:00+00:00')),
            new HeldSlot(ActivityKind::Reaction, new \DateTimeImmutable('2026-01-01T02:00:00+00:00'), new \DateTimeImmutable('2026-01-01T11:00:00+00:00')),
            new HeldSlot(ActivityKind::Copying, new \DateTimeImmutable('2026-01-01T03:00:00+00:00'), new \DateTimeImmutable('2026-01-01T12:00:00+00:00')),
        ], $heldSlots);
    }

    public function testCharacterWithoutRunningJobHoldsNoSlot(): void
    {
        self::assertSame([], $this->loadHeldSlotsOf([]));
    }

    public function testRunningJobOfAnUnknownActivityIsRejectedInsteadOfBeingIgnored(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        $this->loadHeldSlotsOf([
            $this->job(self::ACTIVITY_UNKNOWN, CachedIndustryJob::STATUS_ACTIVE, '2026-01-01T01:00:00+00:00', '2026-01-01T10:00:00+00:00'),
        ]);
    }

    private function job(int $activityId, string $status, string $start, string $end): CachedIndustryJob
    {
        return (new CachedIndustryJob())
            ->setActivityId($activityId)
            ->setStatus($status)
            ->setStartDate(new \DateTimeImmutable($start))
            ->setEndDate(new \DateTimeImmutable($end));
    }

    /**
     * @param list<CachedIndustryJob> $runningJobs
     *
     * @return list<HeldSlot>
     */
    private function loadHeldSlotsOf(array $runningJobs): array
    {
        $owner = $this->createStub(User::class);
        $owner->method('getId')->willReturn(Uuid::fromString(self::OWNER_ID));
        $project = new IndustryProject($owner);
        $bomLineRepository = $this->createStub(IndustryProjectBomLineRepository::class);
        $bomLineRepository->method('findBy')->willReturn([]);
        $characterRepository = $this->createStub(CharacterRepository::class);
        $characterRepository->method('findByUser')->willReturn([(new Character())->setEveCharacterId(2_112_000_001)->setName('Aria Solberg')]);
        $skillRepository = $this->createStub(CachedCharacterSkillRepository::class);
        $skillRepository->method('findAllSkillsForCharacter')->willReturn([
            CachedCharacterSkill::SKILL_INDUSTRY => (new CachedCharacterSkill())->setSkillId(CachedCharacterSkill::SKILL_INDUSTRY)->setLevel(5),
        ]);
        $jobRepository = $this->createStub(CachedIndustryJobRepository::class);
        $jobRepository->method('findActiveJobsByCharacter')->willReturn($runningJobs);

        $loader = new ProjectPlanningInputLoader(
            $bomLineRepository,
            $jobRepository,
            $characterRepository,
            $skillRepository,
            InMemoryBlueprintCatalog::fromSdeFixture(),
            $this->createStub(IndustryActivityProductRepository::class),
            $this->createStub(IndustryActivitySkillRepository::class),
            new InMemoryUserProductionStructures([self::OWNER_ID => []]),
            new PlannedJobTimeModifier(new InMemoryRigCategories()),
            new InMemoryResearchBaseTimes([]),
        );

        return $loader->load($project)->characters[0]->heldSlots;
    }
}
