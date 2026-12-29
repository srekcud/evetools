<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\ProjectLifecycle;
use App\Enum\ProjectStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectLifecycle::class)]
#[Group('issue-1934')]
final class ProjectLifecycleTest extends TestCase
{
    private const string STORING_REFUSAL = 'The surplus can be stored once the project is selling or completed';
    private const string ALREADY_STORED_REFUSAL = 'The surplus is already stored';

    public function testADraftLifecycleIsDraftWithNoCompletionNorStoredSurplus(): void
    {
        $lifecycle = ProjectLifecycle::draft();

        self::assertSame(ProjectStatus::Draft, $lifecycle->getStatus());
        self::assertFalse($lifecycle->isCompleted());
        self::assertNull($lifecycle->getCompletedAt());
        self::assertFalse($lifecycle->isSurplusStored());
        self::assertNull($lifecycle->getSurplusStoredAt());
    }

    public function testTheFullPathFromDraftToCompletedStampsTheCompletionDate(): void
    {
        $completedAt = new \DateTimeImmutable('2026-11-22T09:30:00+00:00');

        $lifecycle = ProjectLifecycle::draft()->start()->startSelling()->complete($completedAt, false);

        self::assertSame(ProjectStatus::Completed, $lifecycle->getStatus());
        self::assertTrue($lifecycle->isCompleted());
        self::assertSame($completedAt, $lifecycle->getCompletedAt());
    }

    public function testADraftProjectCanBePublishedThenStarted(): void
    {
        $published = ProjectLifecycle::draft()->publish();
        $started = $published->start();

        self::assertSame(ProjectStatus::Published, $published->getStatus());
        self::assertSame(ProjectStatus::InProgress, $started->getStatus());
        self::assertNull($started->getCompletedAt());
    }

    public function testADraftProjectCanStartDirectly(): void
    {
        self::assertSame(ProjectStatus::InProgress, ProjectLifecycle::draft()->start()->getStatus());
    }

    public function testAStartedProjectCannotBePublishedAnymore(): void
    {
        $refusal = $this->refusalOf(static fn (): ProjectLifecycle => ProjectLifecycle::draft()->start()->publish());

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame('Cannot transition from "in_progress" to "published"', $refusal->getMessage());
    }

    public function testADraftProjectCannotStartSelling(): void
    {
        $refusal = $this->refusalOf(static fn (): ProjectLifecycle => ProjectLifecycle::draft()->startSelling());

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame('Cannot transition from "draft" to "selling"', $refusal->getMessage());
    }

    public function testACompletedProjectCannotStartAgain(): void
    {
        $completed = ProjectLifecycle::reaching(ProjectStatus::Completed);

        $refusal = $this->refusalOf(static fn (): ProjectLifecycle => $completed->start());

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame('Cannot transition from "completed" to "in_progress"', $refusal->getMessage());
    }

    public function testAProjectInProgressCannotCompleteDirectlyWithoutPersonalUse(): void
    {
        $inProgress = ProjectLifecycle::draft()->start();

        $refusal = $this->refusalOf(static fn (): ProjectLifecycle => $inProgress->complete(new \DateTimeImmutable('2026-11-22T09:30:00+00:00'), false));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame('Cannot transition from "in_progress" to "completed"', $refusal->getMessage());
    }

    public function testAPersonalUseProjectInProgressCompletesDirectly(): void
    {
        $completedAt = new \DateTimeImmutable('2026-11-23T18:05:00+00:00');

        $lifecycle = ProjectLifecycle::draft()->start()->complete($completedAt, true);

        self::assertSame(ProjectStatus::Completed, $lifecycle->getStatus());
        self::assertSame($completedAt, $lifecycle->getCompletedAt());
    }

    public function testAPersonalUseProjectInProgressCannotStartSelling(): void
    {
        $inProgress = ProjectLifecycle::draft()->start();

        $refusal = $this->refusalOf(static fn (): ProjectLifecycle => $inProgress->moveTo(ProjectStatus::Selling, true, new \DateTimeImmutable('2026-11-22T09:30:00+00:00')));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame('Cannot transition from "in_progress" to "selling"', $refusal->getMessage());
        self::assertSame(ProjectStatus::InProgress, $inProgress->getStatus());
    }

    /** @return iterable<string, array{ProjectStatus, ProjectStatus, bool}> */
    public static function legalMoves(): iterable
    {
        yield 'draft to published' => [ProjectStatus::Draft, ProjectStatus::Published, false];
        yield 'draft to in progress' => [ProjectStatus::Draft, ProjectStatus::InProgress, false];
        yield 'published to in progress' => [ProjectStatus::Published, ProjectStatus::InProgress, false];
        yield 'in progress to selling' => [ProjectStatus::InProgress, ProjectStatus::Selling, false];
        yield 'selling to completed' => [ProjectStatus::Selling, ProjectStatus::Completed, false];
        yield 'selling to completed with personal use' => [ProjectStatus::Selling, ProjectStatus::Completed, true];
        yield 'in progress to completed with personal use' => [ProjectStatus::InProgress, ProjectStatus::Completed, true];
    }

    #[DataProvider('legalMoves')]
    public function testALegalMoveReachesTheTargetAndOnlyCompletionStampsTheDate(ProjectStatus $from, ProjectStatus $target, bool $personalUse): void
    {
        $at = new \DateTimeImmutable('2026-11-22T09:30:00+00:00');

        $moved = ProjectLifecycle::reaching($from)->moveTo($target, $personalUse, $at);

        self::assertSame($target, $moved->getStatus());
        self::assertSame(ProjectStatus::Completed === $target ? $at : null, $moved->getCompletedAt());
    }

    /** @return iterable<string, array{ProjectStatus, ProjectStatus, bool}> */
    public static function illegalMoves(): iterable
    {
        $legalWithoutPersonalUse = [
            'draft' => ['published', 'in_progress'],
            'published' => ['in_progress'],
            'in_progress' => ['selling'],
            'selling' => ['completed'],
            'completed' => [],
        ];
        foreach (ProjectStatus::cases() as $from) {
            foreach (ProjectStatus::cases() as $target) {
                if (!\in_array($target->value, $legalWithoutPersonalUse[$from->value], true)) {
                    yield $from->value . ' to ' . $target->value => [$from, $target, false];
                }
            }
        }
        yield 'draft to completed with personal use' => [ProjectStatus::Draft, ProjectStatus::Completed, true];
        yield 'published to completed with personal use' => [ProjectStatus::Published, ProjectStatus::Completed, true];
        yield 'draft to selling with personal use' => [ProjectStatus::Draft, ProjectStatus::Selling, true];
        yield 'selling to in progress with personal use' => [ProjectStatus::Selling, ProjectStatus::InProgress, true];
        yield 'in progress to selling with personal use' => [ProjectStatus::InProgress, ProjectStatus::Selling, true];
    }

    #[DataProvider('illegalMoves')]
    public function testAnIllegalMoveIsRefusedWithTheTwoStatusesInTheMessage(ProjectStatus $from, ProjectStatus $target, bool $personalUse): void
    {
        $lifecycle = ProjectLifecycle::reaching($from);

        $refusal = $this->refusalOf(static fn (): ProjectLifecycle => $lifecycle->moveTo($target, $personalUse, new \DateTimeImmutable('2026-11-22T09:30:00+00:00')));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame(\sprintf('Cannot transition from "%s" to "%s"', $from->value, $target->value), $refusal->getMessage());
        self::assertSame($from, $lifecycle->getStatus());
    }

    public function testDraftIsNeverATargetEvenWithPersonalUse(): void
    {
        foreach (ProjectStatus::cases() as $from) {
            $lifecycle = ProjectLifecycle::reaching($from);

            $refusal = $this->refusalOf(static fn (): ProjectLifecycle => $lifecycle->moveTo(ProjectStatus::Draft, true, new \DateTimeImmutable('2026-11-22T09:30:00+00:00')));

            self::assertInstanceOf(\DomainException::class, $refusal, $from->value);
            self::assertSame(\sprintf('Cannot transition from "%s" to "draft"', $from->value), $refusal->getMessage());
        }
    }

    public function testAMoveLeavesTheStartingLifecycleUntouched(): void
    {
        $started = ProjectLifecycle::draft()->start();
        $completedAt = new \DateTimeImmutable('2026-11-22T09:30:00+00:00');

        $selling = $started->startSelling();
        $completed = $selling->complete($completedAt, false);

        self::assertNotSame($started, $selling);
        self::assertNotSame($selling, $completed);
        self::assertSame(ProjectStatus::InProgress, $started->getStatus());
        self::assertSame(ProjectStatus::Selling, $selling->getStatus());
        self::assertNull($started->getCompletedAt());
        self::assertNull($selling->getCompletedAt());
    }

    public function testACompletionDoesNotChangeTheLifecycleItStartedFrom(): void
    {
        $selling = ProjectLifecycle::reaching(ProjectStatus::Selling);

        $completed = $selling->complete(new \DateTimeImmutable('2026-11-22T09:30:00+00:00'), false);

        self::assertNotSame($selling, $completed);
        self::assertSame(ProjectStatus::Selling, $selling->getStatus());
        self::assertFalse($selling->isCompleted());
        self::assertNull($selling->getCompletedAt());
    }

    /** @return iterable<string, array{ProjectStatus}> */
    public static function statusesBeforeCompletion(): iterable
    {
        yield 'draft' => [ProjectStatus::Draft];
        yield 'published' => [ProjectStatus::Published];
        yield 'in progress' => [ProjectStatus::InProgress];
        yield 'selling' => [ProjectStatus::Selling];
    }

    #[DataProvider('statusesBeforeCompletion')]
    public function testReachingAStatusBeforeCompletionGivesThatStatusWithoutCompletionDate(ProjectStatus $status): void
    {
        $lifecycle = ProjectLifecycle::reaching($status);

        self::assertSame($status, $lifecycle->getStatus());
        self::assertFalse($lifecycle->isCompleted());
        self::assertNull($lifecycle->getCompletedAt());
        self::assertFalse($lifecycle->isSurplusStored());
    }

    public function testReachingCompletedKeepsTheCompletionDateItIsGiven(): void
    {
        $completedAt = new \DateTimeImmutable('2026-11-21T14:00:00+00:00');

        $lifecycle = ProjectLifecycle::reaching(ProjectStatus::Completed, $completedAt);

        self::assertSame(ProjectStatus::Completed, $lifecycle->getStatus());
        self::assertTrue($lifecycle->isCompleted());
        self::assertSame($completedAt, $lifecycle->getCompletedAt());
    }

    public function testReachingCompletedWithoutADateNeverInventsOne(): void
    {
        $lifecycle = ProjectLifecycle::reaching(ProjectStatus::Completed);

        self::assertSame(ProjectStatus::Completed, $lifecycle->getStatus());
        self::assertTrue($lifecycle->isCompleted());
        self::assertNull($lifecycle->getCompletedAt());
    }

    #[DataProvider('statusesBeforeCompletion')]
    public function testACompletionDateIsRefusedForAnyStatusOtherThanCompleted(ProjectStatus $status): void
    {
        $refusal = $this->refusalOf(static fn (): ProjectLifecycle => ProjectLifecycle::reaching($status, new \DateTimeImmutable('2026-11-21T14:00:00+00:00')));

        self::assertInstanceOf(\InvalidArgumentException::class, $refusal, $status->value);
    }

    /** @return iterable<string, array{ProjectStatus, bool}> */
    public static function storingPermissionByStatus(): iterable
    {
        yield 'draft' => [ProjectStatus::Draft, false];
        yield 'published' => [ProjectStatus::Published, false];
        yield 'in progress' => [ProjectStatus::InProgress, false];
        yield 'selling' => [ProjectStatus::Selling, true];
        yield 'completed' => [ProjectStatus::Completed, true];
    }

    #[DataProvider('storingPermissionByStatus')]
    public function testTheSurplusCanBeStoredOnlyWhenSellingOrCompleted(ProjectStatus $status, bool $expected): void
    {
        self::assertSame($expected, ProjectLifecycle::reaching($status)->canStoreSurplus());
    }

    public function testStoringTheSurplusOfASellingProjectKeepsWhenAndLeavesTheStatusAlone(): void
    {
        $storedAt = new \DateTimeImmutable('2026-11-22T09:30:00+00:00');
        $selling = ProjectLifecycle::reaching(ProjectStatus::Selling);

        $stored = $selling->storingSurplus($storedAt);

        self::assertTrue($stored->isSurplusStored());
        self::assertSame($storedAt, $stored->getSurplusStoredAt());
        self::assertSame(ProjectStatus::Selling, $stored->getStatus());
        self::assertNull($stored->getCompletedAt());
        self::assertFalse($selling->isSurplusStored());
        self::assertNull($selling->getSurplusStoredAt());
    }

    public function testStoringTheSurplusOfACompletedProjectKeepsItsCompletionDate(): void
    {
        $completedAt = new \DateTimeImmutable('2026-11-21T14:00:00+00:00');
        $storedAt = new \DateTimeImmutable('2026-11-22T09:30:00+00:00');

        $stored = ProjectLifecycle::reaching(ProjectStatus::Completed, $completedAt)->storingSurplus($storedAt);

        self::assertSame(ProjectStatus::Completed, $stored->getStatus());
        self::assertSame($completedAt, $stored->getCompletedAt());
        self::assertSame($storedAt, $stored->getSurplusStoredAt());
    }

    public function testCompletingAProjectWhoseSurplusIsStoredKeepsTheStoredDate(): void
    {
        $storedAt = new \DateTimeImmutable('2026-11-22T09:30:00+00:00');
        $completedAt = new \DateTimeImmutable('2026-11-24T10:00:00+00:00');

        $completed = ProjectLifecycle::reaching(ProjectStatus::Selling)->storingSurplus($storedAt)->complete($completedAt, false);

        self::assertSame($completedAt, $completed->getCompletedAt());
        self::assertSame($storedAt, $completed->getSurplusStoredAt());
    }

    /** @return iterable<string, array{ProjectStatus}> */
    public static function statusesWhereTheSurplusCannotBeStored(): iterable
    {
        yield 'draft' => [ProjectStatus::Draft];
        yield 'published' => [ProjectStatus::Published];
        yield 'in progress' => [ProjectStatus::InProgress];
    }

    #[DataProvider('statusesWhereTheSurplusCannotBeStored')]
    public function testStoringTheSurplusBeforeSellingIsRefused(ProjectStatus $status): void
    {
        $lifecycle = ProjectLifecycle::reaching($status);

        $refusal = $this->refusalOf(static fn (): ProjectLifecycle => $lifecycle->storingSurplus(new \DateTimeImmutable('2026-11-22T09:30:00+00:00')));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame(self::STORING_REFUSAL, $refusal->getMessage());
        self::assertFalse($lifecycle->isSurplusStored());
        self::assertNull($lifecycle->getSurplusStoredAt());
    }

    public function testStoringTheSurplusASecondTimeIsRefusedAndKeepsTheFirstDate(): void
    {
        $firstAt = new \DateTimeImmutable('2026-11-22T09:30:00+00:00');
        $secondAt = new \DateTimeImmutable('2026-11-22T11:45:00+00:00');
        $stored = ProjectLifecycle::reaching(ProjectStatus::Selling)->storingSurplus($firstAt);

        $refusal = $this->refusalOf(static fn (): ProjectLifecycle => $stored->storingSurplus($secondAt));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame(self::ALREADY_STORED_REFUSAL, $refusal->getMessage());
        self::assertSame($firstAt, $stored->getSurplusStoredAt());
    }

    public function testStoringTheSurplusASecondTimeOfACompletedProjectIsRefused(): void
    {
        $stored = ProjectLifecycle::reaching(ProjectStatus::Completed, new \DateTimeImmutable('2026-11-21T14:00:00+00:00'))
            ->storingSurplus(new \DateTimeImmutable('2026-11-22T09:30:00+00:00'));

        $refusal = $this->refusalOf(static fn (): ProjectLifecycle => $stored->storingSurplus(new \DateTimeImmutable('2026-11-22T11:45:00+00:00')));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame(self::ALREADY_STORED_REFUSAL, $refusal->getMessage());
    }

    private function refusalOf(callable $action): \Throwable
    {
        try {
            $action();
        } catch (\Throwable $refusal) {
            return $refusal;
        }

        self::fail('The action was expected to be refused');
    }
}
