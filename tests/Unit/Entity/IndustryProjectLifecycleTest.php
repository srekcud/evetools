<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProject;
use App\Entity\ProjectLifecycle;
use App\Entity\ProjectUsage;
use App\Entity\User;
use App\Enum\ProjectStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProject::class)]
#[Group('issue-1934')]
final class IndustryProjectLifecycleTest extends TestCase
{
    public function testANewProjectIsADraftWithNoCompletionDate(): void
    {
        $project = new IndustryProject(new User());

        self::assertSame(ProjectStatus::Draft, $project->getStatus());
        self::assertFalse($project->isCompleted());
        self::assertNull($project->getCompletedAt());
        self::assertSame(ProjectStatus::Draft, $project->getLifecycle()->getStatus());
    }

    public function testAdvancingAProjectMovesItAlongTheLifecycleAndReturnsTheProject(): void
    {
        $project = new IndustryProject(new User());

        $returned = $project->advanceTo(ProjectStatus::Published, new \DateTimeImmutable('2026-11-22T09:30:00+00:00'));

        self::assertSame($project, $returned);
        self::assertSame(ProjectStatus::Published, $project->getStatus());
        self::assertSame(ProjectStatus::Published, $project->getLifecycle()->getStatus());
        self::assertNull($project->getCompletedAt());
    }

    public function testAdvancingASellingProjectToCompletedStampsTheCompletionDate(): void
    {
        $completedAt = new \DateTimeImmutable('2026-11-22T09:30:00+00:00');
        $project = (new IndustryProject(new User()))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));

        $project->advanceTo(ProjectStatus::Completed, $completedAt);

        self::assertSame(ProjectStatus::Completed, $project->getStatus());
        self::assertTrue($project->isCompleted());
        self::assertSame($completedAt, $project->getCompletedAt());
        self::assertSame($completedAt, $project->getLifecycle()->getCompletedAt());
    }

    public function testAProjectInProgressCannotCompleteDirectlyUnlessItIsForPersonalUse(): void
    {
        $project = (new IndustryProject(new User()))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $lifecycleBefore = $project->getLifecycle();

        $refusal = null;
        try {
            $project->advanceTo(ProjectStatus::Completed, new \DateTimeImmutable('2026-11-22T09:30:00+00:00'));
        } catch (\DomainException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame('Cannot transition from "in_progress" to "completed"', $refusal->getMessage());
        self::assertSame($lifecycleBefore, $project->getLifecycle());
        self::assertSame(ProjectStatus::InProgress, $project->getStatus());
        self::assertNull($project->getCompletedAt());
    }

    public function testAPersonalUseProjectInProgressCompletesDirectly(): void
    {
        $completedAt = new \DateTimeImmutable('2026-11-23T18:05:00+00:00');
        $project = (new IndustryProject(new User()))
            ->changeUsage(ProjectUsage::reaching(true, true))
            ->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));

        $project->advanceTo(ProjectStatus::Completed, $completedAt);

        self::assertSame(ProjectStatus::Completed, $project->getStatus());
        self::assertSame($completedAt, $project->getCompletedAt());
    }

    public function testChangingTheLifecycleRestoresAKnownStateWithoutGoingThroughTheTransitions(): void
    {
        $completedAt = new \DateTimeImmutable('2026-11-21T14:00:00+00:00');
        $restored = ProjectLifecycle::reaching(ProjectStatus::Completed, $completedAt);
        $project = new IndustryProject(new User());

        $returned = $project->changeLifecycle($restored);

        self::assertSame($project, $returned);
        self::assertSame($restored, $project->getLifecycle());
        self::assertSame(ProjectStatus::Completed, $project->getStatus());
        self::assertTrue($project->isCompleted());
        self::assertSame($completedAt, $project->getCompletedAt());
    }

    public function testMarkingTheSurplusStoredOfASellingProjectKeepsWhenAndByWhom(): void
    {
        $storer = new User();
        $storedAt = new \DateTimeImmutable('2026-11-22T09:30:00+00:00');
        $project = (new IndustryProject(new User()))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));

        $returned = $project->markSurplusStored($storer, $storedAt);

        self::assertSame($project, $returned);
        self::assertSame($storedAt, $project->getSurplusStoredAt());
        self::assertSame($storer, $project->getSurplusStoredBy());
        self::assertSame($storedAt, $project->getLifecycle()->getSurplusStoredAt());
        self::assertSame(ProjectStatus::Selling, $project->getStatus());
    }

    public function testMarkingTheSurplusStoredOfADraftProjectIsRefusedAndKeepsNeitherDateNorUser(): void
    {
        $project = new IndustryProject(new User());

        $refusal = null;
        try {
            $project->markSurplusStored(new User(), new \DateTimeImmutable('2026-11-22T09:30:00+00:00'));
        } catch (\DomainException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame('The surplus can be stored once the project is selling or completed', $refusal->getMessage());
        self::assertNull($project->getSurplusStoredAt());
        self::assertNull($project->getSurplusStoredBy());
    }

    public function testMarkingTheSurplusStoredASecondTimeIsRefusedAndKeepsTheFirstDeclaration(): void
    {
        $firstStorer = new User();
        $firstStoredAt = new \DateTimeImmutable('2026-11-22T09:30:00+00:00');
        $project = (new IndustryProject(new User()))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $project->markSurplusStored($firstStorer, $firstStoredAt);

        $refusal = null;
        try {
            $project->markSurplusStored(new User(), new \DateTimeImmutable('2026-11-22T11:45:00+00:00'));
        } catch (\DomainException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame('The surplus is already stored', $refusal->getMessage());
        self::assertSame($firstStoredAt, $project->getSurplusStoredAt());
        self::assertSame($firstStorer, $project->getSurplusStoredBy());
    }

    public function testMarkingTheSurplusStoredOfACompletedProjectKeepsItsCompletionDate(): void
    {
        $completedAt = new \DateTimeImmutable('2026-11-21T14:00:00+00:00');
        $project = (new IndustryProject(new User()))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed, $completedAt));

        $project->markSurplusStored(new User(), new \DateTimeImmutable('2026-11-22T09:30:00+00:00'));

        self::assertSame(ProjectStatus::Completed, $project->getStatus());
        self::assertSame($completedAt, $project->getCompletedAt());
    }
}
