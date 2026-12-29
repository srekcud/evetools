<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectParticipant;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Service\Industry\Project\ProjectContributionService;
use App\Service\Industry\Project\UnclaimedStockBulkAllocator;
use App\Service\Industry\Project\UnclaimedStockGuard;
use App\Service\Industry\Project\UnclaimedStockLine;
use App\Service\Industry\Project\UnclaimedStockLines;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

#[CoversClass(UnclaimedStockBulkAllocator::class)]
#[Group('issue-1771')]
final class UnclaimedStockBulkAllocatorTest extends TestCase
{
    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;

    private User $owner;
    private IndustryProject $project;
    private IndustryProjectParticipant $ownerParticipant;
    private IndustryProjectParticipant $member;
    private IndustryProjectBomLine $tritanium;
    private IndustryProjectBomLine $pyerite;
    private UnclaimedStockLines&Stub $unclaimedLines;
    private UnclaimedStockGuard&MockObject $guard;
    private ProjectContributionService&MockObject $contributionService;
    private EntityManagerInterface&MockObject $entityManager;
    private UnclaimedStockBulkAllocator $allocator;

    protected function setUp(): void
    {
        $this->owner = new User();
        $this->project = (new IndustryProject())->setOwner($this->owner)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->ownerParticipant = (new IndustryProjectParticipant())->setUser($this->owner)->setRole(ParticipantRole::Owner)->setStatus(ParticipantStatus::Accepted);
        $this->member = (new IndustryProjectParticipant())->setUser(new User())->setRole(ParticipantRole::Member)->setStatus(ParticipantStatus::Accepted);
        $this->project->addMember($this->ownerParticipant);
        $this->project->addMember($this->member);
        $this->tritanium = (new IndustryProjectBomLine())->setTypeId(self::TRITANIUM_TYPE_ID)->setTypeName('Tritanium')->setRequiredQuantity(100)->setIsJob(false)->setLaunchPrice(5.0);
        $this->pyerite = (new IndustryProjectBomLine())->setTypeId(self::PYERITE_TYPE_ID)->setTypeName('Pyerite')->setRequiredQuantity(40)->setIsJob(false)->setLaunchPrice(null);
        $this->project->addBomItem($this->tritanium);
        $this->project->addBomItem($this->pyerite);

        $this->unclaimedLines = $this->createStub(UnclaimedStockLines::class);
        $this->unclaimedLines->method('of')->willReturn([
            new UnclaimedStockLine($this->tritanium->getId()->toRfc4122(), self::TRITANIUM_TYPE_ID, 'Tritanium', 50),
            new UnclaimedStockLine($this->pyerite->getId()->toRfc4122(), self::PYERITE_TYPE_ID, 'Pyerite', 20),
        ]);
        $this->guard = $this->createMock(UnclaimedStockGuard::class);
        $this->contributionService = $this->createMock(ProjectContributionService::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $work): mixed => $work());
        $this->allocator = new UnclaimedStockBulkAllocator($this->unclaimedLines, $this->guard, $this->contributionService, $this->entityManager);
    }

    public function testAssignAllCreditsTheRecipientEveryLineWithALaunchPriceAtItsFullUnclaimedQuantity(): void
    {
        $contribution = new IndustryProjectContribution();
        $this->contributionService->expects(self::once())->method('assignUnclaimedStock')->with($this->member, $this->tritanium, 50, $this->owner)->willReturn($contribution);
        $this->contributionService->expects(self::never())->method('donateUnclaimedStock');
        $this->guard->expects(self::once())->method('assertWithin')->with($this->tritanium, 50);

        $allocation = $this->allocator->assignAll($this->project, $this->member, $this->owner);

        self::assertSame([$contribution], $allocation->contributions);
    }

    public function testAssignAllShowsTheLinesWithoutALaunchPriceAsSkippedInsteadOfValuingThemAtZero(): void
    {
        $this->contributionService->method('assignUnclaimedStock')->willReturn(new IndustryProjectContribution());

        $allocation = $this->allocator->assignAll($this->project, $this->member, $this->owner);

        self::assertSame([[self::PYERITE_TYPE_ID, 20]], array_map(static fn (UnclaimedStockLine $line): array => [$line->typeId, $line->quantity], $allocation->skippedLines));
    }

    public function testDonateAllGivesEveryLineToTheOwnerEvenWithoutALaunchPriceAndSkipsNothing(): void
    {
        $calls = [];
        $this->contributionService->expects(self::exactly(2))->method('donateUnclaimedStock')->willReturnCallback(
            function (IndustryProjectParticipant $recipient, IndustryProjectBomLine $line, int $quantity) use (&$calls): IndustryProjectContribution {
                $calls[] = [$recipient, $line->getTypeId(), $quantity];

                return new IndustryProjectContribution();
            },
        );
        $this->contributionService->expects(self::never())->method('assignUnclaimedStock');

        $allocation = $this->allocator->donateAll($this->project, $this->owner);

        self::assertSame([[$this->ownerParticipant, self::TRITANIUM_TYPE_ID, 50], [$this->ownerParticipant, self::PYERITE_TYPE_ID, 20]], $calls);
        self::assertSame([], $allocation->skippedLines);
        self::assertCount(2, $allocation->contributions);
    }

    public function testEveryWriteRunsInOneTransaction(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('wrapInTransaction')->willReturnCallback(static fn (callable $work): mixed => $work());
        $this->contributionService->method('donateUnclaimedStock')->willReturn(new IndustryProjectContribution());
        $allocator = new UnclaimedStockBulkAllocator($this->unclaimedLines, $this->guard, $this->contributionService, $entityManager);

        $allocator->donateAll($this->project, $this->owner);
    }

    public function testALineRefusedByTheGuardAbortsTheWholeAllocation(): void
    {
        $this->guard->method('assertWithin')->willReturnCallback(function (IndustryProjectBomLine $line): void {
            if ($line === $this->pyerite) {
                throw new \DomainException('The quantity exceeds the unclaimed stock of the line (10).');
            }
        });
        $this->contributionService->method('donateUnclaimedStock')->willReturn(new IndustryProjectContribution());

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('exceeds the unclaimed stock');

        $this->allocator->donateAll($this->project, $this->owner);
    }

    public function testAllocatingWithoutAnyUnclaimedStockIsRefused(): void
    {
        $unclaimedLines = $this->createStub(UnclaimedStockLines::class);
        $unclaimedLines->method('of')->willReturn([]);
        $allocator = new UnclaimedStockBulkAllocator($unclaimedLines, $this->guard, $this->contributionService, $this->entityManager);
        $this->contributionService->expects(self::never())->method('donateUnclaimedStock');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('no unclaimed stock');

        $allocator->donateAll($this->project, $this->owner);
    }

    public function testAssigningWhenNoLineHasALaunchPriceIsRefusedInsteadOfWritingNothingSilently(): void
    {
        $this->tritanium->setLaunchPrice(null);
        $this->contributionService->expects(self::never())->method('assignUnclaimedStock');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('launch price');

        $this->allocator->assignAll($this->project, $this->member, $this->owner);
    }
}
