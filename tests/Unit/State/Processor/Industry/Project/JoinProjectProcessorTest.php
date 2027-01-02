<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Post;
use App\ApiResource\Industry\Project\IndustryProjectResource;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectParticipant;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\JoinRequestNotifier;
use App\Service\Industry\Project\LineReservationService;
use App\Service\Mercure\MercurePublisherService;
use App\Service\Notification\NotificationDispatcher;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use App\State\Processor\Industry\Project\JoinProjectProcessor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Uid\Uuid;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;

#[CoversClass(JoinProjectProcessor::class)]
#[AllowMockObjectsWithoutExpectations]
class JoinProjectProcessorTest extends TestCase
{
    private const SHORT_LINK_CODE = 'aB3dE5fG';
    private const OWNER_CORPORATION_ID = 98000001;
    private const OTHER_CORPORATION_ID = 98000002;

    private Security&Stub $security;
    private EntityManagerInterface&MockObject $entityManager;
    private HubInterface&MockObject $hub;
    private IndustryProject $project;

    /** @var IndustryProjectParticipant[] */
    private array $memberships = [];

    private JoinProjectProcessor $processor;

    /** @var list<User> */
    private array $notifiedUsers = [];

    /** @var list<IndustryProject> */
    private array $projectsWhoseLinesWentToTheOwner = [];

    protected function setUp(): void
    {
        $owner = $this->createStub(User::class);
        $owner->method('getCorporationId')->willReturn(self::OWNER_CORPORATION_ID);

        $this->project = (new IndustryProject($owner))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Published))->share();
        (new \ReflectionProperty(IndustryProject::class, 'shortLinkCode'))->setValue($this->project, self::SHORT_LINK_CODE);
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($this->project, Uuid::v4());

        $this->security = $this->createStub(Security::class);

        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('findByShortLinkCode')->willReturnMap([[self::SHORT_LINK_CODE, $this->project]]);

        // In-memory repository: findOneBy matches every criterion against the stored rows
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

        $dispatcher = $this->createStub(NotificationDispatcher::class);
        $dispatcher->method('dispatch')->willReturnCallback(function (User $user): void {
            $this->notifiedUsers[] = $user;
        });

        $lineReservations = $this->createStub(LineReservationService::class);
        $lineReservations->method('reserveAllLinesForOwner')->willReturnCallback(function (IndustryProject $project): void {
            $this->projectsWhoseLinesWentToTheOwner[] = $project;
        });

        $this->processor = new JoinProjectProcessor(
            new AuthenticatedUser($this->security),
            $projectRepository,
            $memberRepository,
            new ProjectResourceMapper(new ProjectRawMaterialSafetyMargins($this->createStub(IndustryUserSettingsRepository::class))),
            $this->entityManager,
            new MercurePublisherService($this->hub, new NullLogger()),
            new JoinRequestNotifier($dispatcher),
            $lineReservations);
    }

    // --- Current behavior (guards) ---

    public function testNewUserFromOwnerCorporationIsAutoAccepted(): void
    {
        $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);
        $this->assignIdsOnFlush();

        $resource = $this->join();

        self::assertCount(1, $this->project->getMembers());
        $membership = $this->project->getMembers()->first();
        self::assertSame('accepted', $membership->getStatus()->value);
        self::assertSame('member', $membership->getRole()->value);
        self::assertSame('member', $resource->myRole);
    }

    #[Group('issue-1357')]
    public function testFirstMemberAcceptedOnASoloProjectTakesOverTheLinesOfTheOwnerBeforeTheyFallIntoToAssign(): void
    {
        $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);
        $this->assignIdsOnFlush();

        $this->join();

        self::assertSame([$this->project], $this->projectsWhoseLinesWentToTheOwner);
    }

    #[Group('issue-1357')]
    public function testPendingRequestOnASoloProjectLeavesTheLinesImplicit(): void
    {
        $this->actAs('Stranger', self::OTHER_CORPORATION_ID);
        $this->assignIdsOnFlush();

        $this->join();

        self::assertSame([], $this->projectsWhoseLinesWentToTheOwner);
    }

    #[Group('issue-1357')]
    public function testSecondAcceptedMemberDoesNotTouchTheReservationsOfTheOwner(): void
    {
        $firstMateUser = $this->createStub(User::class);
        $firstMateUser->method('getCorporationId')->willReturn(self::OWNER_CORPORATION_ID);
        $this->addMembership($firstMateUser, ParticipantRole::Member, ParticipantStatus::Accepted);
        $this->actAs('Second Mate', self::OWNER_CORPORATION_ID);
        $this->assignIdsOnFlush();

        $this->join();

        self::assertSame([], $this->projectsWhoseLinesWentToTheOwner);
    }

    #[Group('issue-362')]
    public function testPrivatePublishedProjectIsNotFoundByItsCodeAndNobodyJoins(): void
    {
        $this->project->makePrivate();
        $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);
        $this->entityManager->expects($this->never())->method('flush');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Project not found');

        $this->join();
    }

    #[Group('issue-362')]
    public function testPrivateDraftProjectIsNotFoundByItsCodeRatherThanClosedToNewMembers(): void
    {
        $this->project->makePrivate()->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Project not found');

        $this->join();
    }

    #[Group('issue-362')]
    #[Group('issue-1174')]
    public function testDraftProjectThatIsNotPrivateIsNotOpenToNewMembersYet(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);
        $this->entityManager->expects($this->never())->method('flush');

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('This project is not open to new members yet');

        $this->join();
    }

    #[Group('issue-1174')]
    public function testSellingProjectIsNoLongerAcceptingNewMembers(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);
        $this->entityManager->expects($this->never())->method('flush');

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('This project is no longer accepting new members');

        $this->join();
    }

    #[Group('issue-362')]
    public function testInProgressProjectThatIsNotPrivateAcceptsAMemberOfTheOwnerCorporation(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);
        $this->assignIdsOnFlush();

        $resource = $this->join();

        self::assertSame('accepted', $resource->myStatus);
    }

    public function testNewUserFromAnotherCorporationIsPending(): void
    {
        $this->actAs('Stranger', self::OTHER_CORPORATION_ID);
        $this->assignIdsOnFlush();

        $this->join();

        self::assertCount(1, $this->project->getMembers());
        self::assertSame('pending', $this->project->getMembers()->first()->getStatus()->value);
    }

    public function testAcceptedMemberCannotJoinAgain(): void
    {
        $user = $this->actAs('Alice', self::OTHER_CORPORATION_ID);
        $this->addMembership($user, ParticipantRole::Member, ParticipantStatus::Accepted);

        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');

        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('You are already a member of this project');

        $this->join();
    }

    // --- Issue #10: a removed (kicked) member may ask to join again ---
    // Decision: the existing row is reused (unique constraint on project_id + user_id),
    // it goes back to "pending" even for the owner's corporation (no auto-accept, otherwise
    // a kick would be undone instantly), and the previous role is reset to "member".

    public function testRemovedMemberFromAnotherCorporationRejoinsAsPendingReusingHisMembership(): void
    {
        $user = $this->actAs('Bob', self::OTHER_CORPORATION_ID);
        $membership = $this->addMembership($user, ParticipantRole::Member, ParticipantStatus::Removed);

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update) use ($membership): bool {
                $payload = json_decode($update->getData(), true);

                return $update->getTopics() === ['/group-project/' . $this->project->getId()->toRfc4122() . '/events']
                    && $payload['action'] === 'member_joined'
                    && $payload['data']['memberId'] === $membership->getId()->toRfc4122()
                    && $payload['data']['characterName'] === 'Bob'
                    && $payload['data']['role'] === 'member'
                    && $payload['data']['status'] === 'pending';
            }));

        $this->join();

        self::assertCount(1, $this->project->getMembers());
        self::assertSame($membership, $this->project->getMembers()->first());
        self::assertSame('pending', $membership->getStatus()->value);
    }

    public function testRemovedMemberFromOwnerCorporationRejoinsAsPending(): void
    {
        $user = $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);
        $membership = $this->addMembership($user, ParticipantRole::Member, ParticipantStatus::Removed);

        $this->join();

        self::assertCount(1, $this->project->getMembers());
        self::assertSame('pending', $membership->getStatus()->value);
    }

    public function testMemberWhoLeftFromOwnerCorporationRejoinsAsPendingMemberOnTheSameMembership(): void
    {
        $user = $this->actAs('Returning Pilot', self::OWNER_CORPORATION_ID);
        $membership = $this->addMembership($user, ParticipantRole::Member, ParticipantStatus::Accepted);
        $membership->setStatus(ParticipantStatus::Removed);

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->join();

        self::assertCount(1, $this->project->getMembers());
        self::assertSame($membership, $this->project->getMembers()->first());
        self::assertSame(ParticipantStatus::Pending, $membership->getStatus());
        self::assertSame(ParticipantRole::Member, $membership->getRole());
        self::assertSame('pending', $resource->myStatus);
        self::assertSame('member', $resource->myRole);
    }

    public function testRemovedAdminRejoinsAsPlainMember(): void
    {
        $user = $this->actAs('Former Admin', self::OTHER_CORPORATION_ID);
        $membership = $this->addMembership($user, ParticipantRole::Admin, ParticipantStatus::Removed);

        $resource = $this->join();

        self::assertSame('member', $membership->getRole()->value);
        self::assertSame('pending', $membership->getStatus()->value);
        self::assertSame('member', $resource->myRole);
    }

    // --- Join outcome: the returned resource tells whether the membership is accepted or pending ---
    // The role alone cannot tell: a pending member also has a role ("member"), so the join
    // view redirected pending users to the detail page, which answers 403 to them.

    public function testSameCorporationJoinReturnsAcceptedStatus(): void
    {
        $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);
        $this->assignIdsOnFlush();

        $resource = $this->join();

        self::assertTrue(property_exists($resource, 'myStatus'), 'IndustryProjectResource::$myStatus is missing');
        self::assertSame('accepted', $resource->myStatus);
    }

    public function testOtherCorporationJoinReturnsPendingStatus(): void
    {
        $this->actAs('Stranger', self::OTHER_CORPORATION_ID);
        $this->assignIdsOnFlush();

        $resource = $this->join();

        self::assertTrue(property_exists($resource, 'myStatus'), 'IndustryProjectResource::$myStatus is missing');
        self::assertSame('pending', $resource->myStatus);
        self::assertSame('member', $resource->myRole);
    }

    public function testRemovedMemberRejoiningReturnsPendingStatus(): void
    {
        $user = $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);
        $this->addMembership($user, ParticipantRole::Member, ParticipantStatus::Removed);

        $resource = $this->join();

        self::assertTrue(property_exists($resource, 'myStatus'), 'IndustryProjectResource::$myStatus is missing');
        self::assertSame('pending', $resource->myStatus);
        self::assertSame('member', $resource->myRole);
    }

    #[Group('issue-1219')]
    public function testPendingRequestFromAnotherCorporationNotifiesTheOwnerAndTheAcceptedAdmins(): void
    {
        $admin = $this->createStub(User::class);
        $this->project->enrolOwner();
        $this->addMembership($admin, ParticipantRole::Admin, ParticipantStatus::Accepted);
        $this->actAs('Stranger', self::OTHER_CORPORATION_ID);
        $this->assignIdsOnFlush();

        $this->join();

        self::assertSame([$this->project->getOwner(), $admin], $this->notifiedUsers);
    }

    #[Group('issue-1219')]
    public function testRemovedMemberRejoiningNotifiesTheOwner(): void
    {
        $user = $this->actAs('Bob', self::OTHER_CORPORATION_ID);
        $this->project->enrolOwner();
        $this->addMembership($user, ParticipantRole::Member, ParticipantStatus::Removed);

        $this->join();

        self::assertSame([$this->project->getOwner()], $this->notifiedUsers);
    }

    #[Group('issue-1219')]
    public function testAutoAcceptedJoinFromTheOwnerCorporationNotifiesNobody(): void
    {
        $this->project->enrolOwner();
        $this->actAs('Corp Mate', self::OWNER_CORPORATION_ID);
        $this->assignIdsOnFlush();

        $this->join();

        self::assertSame([], $this->notifiedUsers);
    }

    private function join(): IndustryProjectResource
    {
        return $this->processor->process(null, new Post(), ['shortLinkCode' => self::SHORT_LINK_CODE]);
    }

    private function actAs(string $characterName, int $corporationId): User&Stub
    {
        $character = $this->createStub(Character::class);
        $character->method('getName')->willReturn($characterName);

        $user = $this->createStub(User::class);
        $user->method('getMainCharacter')->willReturn($character);
        $user->method('getCorporationId')->willReturn($corporationId);
        $this->security->method('getUser')->willReturn($user);

        return $user;
    }

    private function addMembership(User $user, ParticipantRole $role, ParticipantStatus $status): IndustryProjectParticipant
    {
        $membership = new IndustryProjectParticipant();
        $membership->setUser($user);
        $membership->setRole($role);
        $membership->setStatus($status);
        (new \ReflectionProperty(IndustryProjectParticipant::class, 'id'))->setValue($membership, Uuid::v4());
        $this->project->enrol($membership);

        $this->memberships[] = $membership;

        return $membership;
    }

    /** Simulates Doctrine generating the UUID of new memberships on flush. */
    private function assignIdsOnFlush(): void
    {
        $this->entityManager->method('flush')->willReturnCallback(function (): void {
            foreach ($this->project->getMembers() as $membership) {
                if ($membership->getId() === null) {
                    (new \ReflectionProperty(IndustryProjectParticipant::class, 'id'))->setValue($membership, Uuid::v4());
                }
            }
        });
    }

    /**
     * @param array<string, mixed> $criteria
     */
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
