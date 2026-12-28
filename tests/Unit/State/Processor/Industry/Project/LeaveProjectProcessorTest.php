<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Post;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\CharacterActiveProject;
use App\Service\Industry\Project\LineReservationService;
use App\Entity\Character;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectParticipant;
use App\Entity\User;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Mercure\MercurePublisherService;
use App\State\Processor\Industry\Project\LeaveProjectProcessor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Uid\Uuid;

#[CoversClass(LeaveProjectProcessor::class)]
#[AllowMockObjectsWithoutExpectations]
class LeaveProjectProcessorTest extends TestCase
{
    private Security&Stub $security;
    private IndustryProjectRepository&Stub $projectRepository;
    private EntityManagerInterface&MockObject $entityManager;
    private HubInterface&MockObject $hub;
    private CharacterActiveProject&MockObject $characterActiveProject;
    private IndustryProject $project;
    private LeaveProjectProcessor $processor;

    private array $memberships = [];

    protected function setUp(): void
    {
        $this->project = (new IndustryProject());
        $this->project->setOwner($this->createStub(User::class));
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($this->project, Uuid::v4());

        $this->security = $this->createStub(Security::class);
        $this->projectRepository = $this->createStub(IndustryProjectRepository::class);
        $this->projectRepository->method('find')->willReturnCallback(
            fn (Uuid $id): ?IndustryProject => $id->equals($this->project->getId()) ? $this->project : null,
        );

        $memberRepository = $this->createStub(IndustryProjectParticipantRepository::class);
        $memberRepository->method('findOneBy')->willReturnCallback(
            function (array $criteria): ?IndustryProjectParticipant {
                foreach ($this->memberships as $membership) {
                    if ($this->membershipMatches($membership, $criteria)) {
                        return $membership;
                    }
                }

                return null;
            },
        );

        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->hub = $this->createMock(HubInterface::class);
        $this->characterActiveProject = $this->createMock(CharacterActiveProject::class);

        $this->processor = new LeaveProjectProcessor(
            new AuthenticatedUser($this->security),
            $this->projectRepository,
            $memberRepository,
            $this->entityManager,
            new MercurePublisherService($this->hub, new NullLogger()),
            $this->createStub(LineReservationService::class),
            $this->characterActiveProject);
    }

    public function testThrowsUnauthorizedWhenNoUser(): void
    {
        $this->security->method('getUser')->willReturn(null);

        $this->expectException(UnauthorizedHttpException::class);

        $this->leave();
    }

    public function testThrowsNotFoundWhenProjectDoesNotExist(): void
    {
        $this->actAs('Lost Pilot');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Project not found');

        $this->processor->process(null, new Post(), ['projectId' => Uuid::v4()->toRfc4122()]);
    }

    public function testThrowsNotFoundWhenUserIsNotAMember(): void
    {
        $this->actAs('Outsider');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('You are not a member of this project');

        $this->leave();
    }

    #[DataProvider('membershipStatusesOtherThanAccepted')]
    public function testMemberWhoseMembershipIsNotAcceptedCannotLeave(ParticipantStatus $status): void
    {
        $user = $this->actAs('Not Accepted Pilot');
        $membership = $this->addMembership($user, ParticipantRole::Member, $status);

        $this->entityManager->expects($this->never())->method('remove');
        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');

        try {
            $this->leave();
            self::fail('A membership that is not accepted must not be able to leave');
        } catch (NotFoundHttpException $e) {
            self::assertSame('You are not a member of this project', $e->getMessage());
        }

        self::assertSame($status, $membership->getStatus());
    }

    public static function membershipStatusesOtherThanAccepted(): iterable
    {
        yield 'pending' => [ParticipantStatus::Pending];
        yield 'removed' => [ParticipantStatus::Removed];
    }

    public function testMembershipOnAnotherProjectDoesNotAllowLeavingThisOne(): void
    {
        $user = $this->actAs('Wandering Pilot');
        $otherProject = (new IndustryProject());
        $otherProject->setOwner($this->createStub(User::class));
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($otherProject, Uuid::v4());
        $otherMembership = $this->addMembership($user, ParticipantRole::Member, ParticipantStatus::Accepted, $otherProject);

        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');

        try {
            $this->leave();
            self::fail('A membership on another project must not allow leaving this one');
        } catch (NotFoundHttpException $e) {
            self::assertSame('You are not a member of this project', $e->getMessage());
        }

        self::assertSame(ParticipantStatus::Accepted, $otherMembership->getStatus());
        self::assertSame($otherProject, $otherMembership->getProject());
    }

    public function testOwnerCannotLeave(): void
    {
        $user = $this->actAs('Owner Pilot');
        $membership = $this->addMembership($user, ParticipantRole::Owner, ParticipantStatus::Accepted);

        $this->entityManager->expects($this->never())->method('remove');
        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');

        try {
            $this->leave();
            self::fail('The owner must not be able to leave his project');
        } catch (BadRequestHttpException $e) {
            self::assertSame('Owner cannot leave the project', $e->getMessage());
        }

        self::assertSame(ParticipantStatus::Accepted, $membership->getStatus());
        self::assertSame(ParticipantRole::Owner, $membership->getRole());
    }

    public function testSuccessfulLeave(): void
    {
        $user = $this->actAs('Test Pilot');
        $membership = $this->addMembership($user, ParticipantRole::Member, ParticipantStatus::Accepted);

        $this->expectMemberLeftEvent($membership, 'Test Pilot');
        $this->entityManager->expects($this->never())->method('remove');
        $this->entityManager->expects($this->once())->method('flush');

        $this->leave();

        self::assertSame(ParticipantStatus::Removed, $membership->getStatus());
        self::assertContains($membership, $this->project->getMembers());
    }

    public function testMemberWithContributionsLeavesAndKeepsHisContributions(): void
    {
        $user = $this->actAs('Generous Pilot');
        $membership = $this->addMembership($user, ParticipantRole::Member, ParticipantStatus::Accepted);
        $firstApproved = $this->addContribution($membership, 1500, ContributionStatus::Approved);
        $secondApproved = $this->addContribution($membership, 800, ContributionStatus::Approved);
        $pending = $this->addContribution($membership, 320, ContributionStatus::Pending);

        $this->expectMemberLeftEvent($membership, 'Generous Pilot');
        $this->entityManager->expects($this->never())->method('remove');
        $this->entityManager->expects($this->once())->method('flush');

        $this->leave();

        self::assertSame(ParticipantStatus::Removed, $membership->getStatus());
        self::assertSame(ContributionStatus::Approved, $firstApproved->getStatus());
        self::assertSame(ContributionStatus::Approved, $secondApproved->getStatus());
        self::assertSame(ContributionStatus::Pending, $pending->getStatus());
        self::assertSame($membership, $firstApproved->getMember());
        self::assertSame($membership, $secondApproved->getMember());
        self::assertSame($membership, $pending->getMember());
    }

    public function testAdminWithNoContributionsCanLeave(): void
    {
        $user = $this->actAs('Admin Pilot');
        $membership = $this->addMembership($user, ParticipantRole::Admin, ParticipantStatus::Accepted);

        $this->expectMemberLeftEvent($membership, 'Admin Pilot');
        $this->entityManager->expects($this->never())->method('remove');
        $this->entityManager->expects($this->once())->method('flush');

        $this->leave();

        self::assertSame(ParticipantStatus::Removed, $membership->getStatus());
        self::assertContains($membership, $this->project->getMembers());
    }

    #[Group('issue-1249')]
    public function testLeavingClearsTheActiveProjectOfTheCharactersOfTheUserWhoLeaves(): void
    {
        $user = $this->actAs('Test Pilot');
        $this->addMembership($user, ParticipantRole::Member, ParticipantStatus::Accepted);

        $this->characterActiveProject->expects($this->once())->method('clearForParticipant')->with($this->project, $user);

        $this->leave();
    }

    #[Group('issue-1249')]
    public function testARefusedLeaveClearsNoActiveProject(): void
    {
        $user = $this->actAs('Boss Pilot');
        $this->addMembership($user, ParticipantRole::Owner, ParticipantStatus::Accepted);

        $this->characterActiveProject->expects($this->never())->method('clearForParticipant');

        try {
            $this->leave();
            self::fail('The owner must not be able to leave');
        } catch (BadRequestHttpException) {
        }
    }

    private function leave(): void
    {
        $this->processor->process(null, new Post(), ['projectId' => $this->project->getId()->toRfc4122()]);
    }

    private function actAs(string $characterName): User&Stub
    {
        $character = $this->createStub(Character::class);
        $character->method('getName')->willReturn($characterName);

        $user = $this->createStub(User::class);
        $user->method('getMainCharacter')->willReturn($character);
        $this->security->method('getUser')->willReturn($user);

        return $user;
    }

    private function addMembership(User $user, ParticipantRole $role, ParticipantStatus $status, ?IndustryProject $project = null): IndustryProjectParticipant
    {
        $membership = new IndustryProjectParticipant();
        $membership->setUser($user);
        $membership->setRole($role);
        $membership->setStatus($status);
        (new \ReflectionProperty(IndustryProjectParticipant::class, 'id'))->setValue($membership, Uuid::v4());
        ($project ?? $this->project)->addMember($membership);
        $this->memberships[] = $membership;

        return $membership;
    }

    private function addContribution(IndustryProjectParticipant $membership, int $quantity, ContributionStatus $status): IndustryProjectContribution
    {
        $contribution = new IndustryProjectContribution();
        $contribution->setProject($this->project);
        $contribution->setMember($membership);
        $contribution->setType(ContributionType::Material);
        $contribution->setQuantity($quantity);
        $contribution->setStatus($status);

        return $contribution;
    }

    private function expectMemberLeftEvent(IndustryProjectParticipant $membership, string $characterName): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update) use ($membership, $characterName): bool {
                $payload = json_decode($update->getData(), true);

                return $update->getTopics() === ['/group-project/' . $this->project->getId()->toRfc4122() . '/events']
                    && $payload['action'] === 'member_left'
                    && $payload['data'] === [
                        'memberId' => $membership->getId()->toRfc4122(),
                        'characterName' => $characterName,
                    ];
            }));
    }

    private function membershipMatches(IndustryProjectParticipant $membership, array $criteria): bool
    {
        $values = [
            'project' => $membership->getProject(),
            'user' => $membership->getUser(),
            'role' => $membership->getRole(),
            'status' => $membership->getStatus(),
        ];

        foreach ($criteria as $field => $expected) {
            if (!array_key_exists($field, $values)) {
                self::fail("Unexpected criterion '{$field}'");
            }
            $accepted = is_array($expected) ? $expected : [$expected];
            if (!in_array($values[$field], $accepted, true)) {
                return false;
            }
        }

        return true;
    }
}
