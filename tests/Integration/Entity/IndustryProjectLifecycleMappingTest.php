<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\IndustryProject;
use App\Entity\ProjectLifecycle;
use App\Enum\ProjectStatus;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1934')]
final class IndustryProjectLifecycleMappingTest extends IntegrationTestCase
{
    private const string COMPLETED_AT = '2026-11-21 14:00:00';
    private const string SURPLUS_STORED_AT = '2026-11-22 09:30:00';

    public function testACompletedProjectWithItsStoredSurplusSurvivesAPersistAndAReadAfterClearingTheIdentityMap(): void
    {
        $storer = $this->createUser();
        $project = (new IndustryProject())
            ->setOwner($this->createUser())
            ->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed, new \DateTimeImmutable(self::COMPLETED_AT)))
            ->markSurplusStored($storer, new \DateTimeImmutable(self::SURPLUS_STORED_AT));
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->reload($project);

        self::assertSame(ProjectStatus::Completed, $reloaded->getStatus());
        self::assertTrue($reloaded->isCompleted());
        self::assertSame(self::COMPLETED_AT, $reloaded->getCompletedAt()?->format('Y-m-d H:i:s'));
        self::assertSame(self::SURPLUS_STORED_AT, $reloaded->getSurplusStoredAt()?->format('Y-m-d H:i:s'));
        self::assertSame($storer->getId()?->toRfc4122(), $reloaded->getSurplusStoredBy()?->getId()?->toRfc4122());
        self::assertSame(ProjectStatus::Completed, $reloaded->getLifecycle()->getStatus());
    }

    public function testAFreshProjectIsReadBackAsADraftWithNoDates(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser());
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->reload($project);

        self::assertSame(ProjectStatus::Draft, $reloaded->getStatus());
        self::assertNull($reloaded->getCompletedAt());
        self::assertNull($reloaded->getSurplusStoredAt());
    }

    public function testASellingProjectIsReadBackWithoutCompletionDate(): void
    {
        $project = (new IndustryProject())
            ->setOwner($this->createUser())
            ->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->reload($project);

        self::assertSame(ProjectStatus::Selling, $reloaded->getStatus());
        self::assertFalse($reloaded->isCompleted());
        self::assertNull($reloaded->getCompletedAt());
    }

    public function testARowCompletedWithoutCompletionDateIsReadBackWithoutException(): void
    {
        $project = (new IndustryProject())
            ->setOwner($this->createUser())
            ->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed, new \DateTimeImmutable(self::COMPLETED_AT)));
        $this->em->persist($project);
        $this->flushAndClear();
        $this->updateRow($project, "status = 'completed', completed_at = NULL");

        $reloaded = $this->reload($project);

        self::assertSame(ProjectStatus::Completed, $reloaded->getStatus());
        self::assertTrue($reloaded->isCompleted());
        self::assertNull($reloaded->getCompletedAt());
    }

    public function testTheLifecycleIsStoredInTheStatusCompletedAtAndSurplusStoredAtColumns(): void
    {
        $project = (new IndustryProject())
            ->setOwner($this->createUser())
            ->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed, new \DateTimeImmutable(self::COMPLETED_AT)))
            ->markSurplusStored($this->createUser(), new \DateTimeImmutable(self::SURPLUS_STORED_AT));
        $this->em->persist($project);
        $this->flushAndClear();

        $row = $this->em->getConnection()->fetchAssociative(
            'SELECT status, completed_at, surplus_stored_at FROM industry_projects WHERE id = :id',
            ['id' => $project->getId()->toRfc4122()],
        );

        self::assertIsArray($row);
        self::assertSame('completed', $row['status']);
        self::assertSame(self::COMPLETED_AT, substr((string) $row['completed_at'], 0, 19));
        self::assertSame(self::SURPLUS_STORED_AT, substr((string) $row['surplus_stored_at'], 0, 19));
    }

    public function testASqlUpdateOfTheLifecycleColumnsIsSeenByTheProjectAfterARefresh(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser());
        $this->em->persist($project);
        $this->em->flush();
        $this->updateRow($project, "status = 'selling', surplus_stored_at = '" . self::SURPLUS_STORED_AT . "'");

        $this->em->refresh($project);

        self::assertSame(ProjectStatus::Selling, $project->getStatus());
        self::assertSame(self::SURPLUS_STORED_AT, $project->getSurplusStoredAt()?->format('Y-m-d H:i:s'));
    }

    private function reload(IndustryProject $project): IndustryProject
    {
        $this->em->clear();
        $reloaded = $this->em->find(IndustryProject::class, $project->getId());
        self::assertInstanceOf(IndustryProject::class, $reloaded);

        return $reloaded;
    }

    private function updateRow(IndustryProject $project, string $assignments): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE industry_projects SET ' . $assignments . ' WHERE id = :id',
            ['id' => $project->getId()->toRfc4122()],
        );
    }
}
