<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use ApiPlatform\Metadata\GetCollection;
use App\ApiResource\Industry\Project\ProjectParticipantResource;
use App\Entity\Character;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectParticipant;
use App\Entity\User;
use App\Enum\ContributionType;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use App\State\Provider\Industry\Project\ProjectParticipantCollectionProvider;
use App\Service\Industry\Project\ProjectAccessChecker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;

#[CoversClass(ProjectParticipantCollectionProvider::class)]
class ProjectParticipantCollectionProviderTest extends TestCase
{
    private const OWNER_MEMBER_ID = '00000000-0000-0000-0000-000000000001';
    private const ALICE_MEMBER_ID = '00000000-0000-0000-0000-000000000002';
    private const CARL_MEMBER_ID = '00000000-0000-0000-0000-000000000003';
    private const REMOVED_BOB_MEMBER_ID = '00000000-0000-0000-0000-000000000004';

    private User&Stub $owner;
    private IndustryProject $project;

    /** @var IndustryProjectParticipant[] */
    private array $memberships = [];

    /** @var IndustryProjectContribution[] */
    private array $approvedContributions = [];

    private ProjectParticipantCollectionProvider $provider;

    protected function setUp(): void
    {
        $this->owner = $this->createStub(User::class);
        $this->project = new IndustryProject($this->owner);
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($this->project, Uuid::v4());

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->owner);

        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturn($this->project);

        // In-memory repository: findBy matches every criterion against the stored rows
        $memberRepository = $this->createStub(IndustryProjectParticipantRepository::class);
        $memberRepository->method('findBy')->willReturnCallback(
            fn (array $criteria): array => array_values(array_filter(
                $this->memberships,
                fn (IndustryProjectParticipant $membership): bool => $this->membershipMatches($membership, $criteria),
            )),
        );

        $contributionRepository = $this->createStub(IndustryProjectContributionRepository::class);
        $contributionRepository->method('findApprovedByProject')->willReturnCallback(fn (): array => $this->approvedContributions);

        $this->provider = new ProjectParticipantCollectionProvider(
            new AuthenticatedUser($security),
            $projectRepository,
            $memberRepository,
            $contributionRepository,
            new ProjectAccessChecker($memberRepository),
            new ProjectResourceMapper(new ProjectRawMaterialSafetyMargins($this->createStub(IndustryUserSettingsRepository::class))));
    }

    // Issue #10: a removed (kicked) member is no longer listed as a project member
    public function testRemovedMemberIsNotListed(): void
    {
        $this->addMembership(self::OWNER_MEMBER_ID, 'Owner Pilot', ParticipantRole::Owner, ParticipantStatus::Accepted, $this->owner);
        $alice = $this->addMembership(self::ALICE_MEMBER_ID, 'Alice', ParticipantRole::Member, ParticipantStatus::Accepted);
        $this->addMembership(self::CARL_MEMBER_ID, 'Carl', ParticipantRole::Member, ParticipantStatus::Pending);
        $removedBob = $this->addMembership(self::REMOVED_BOB_MEMBER_ID, 'Bob', ParticipantRole::Member, ParticipantStatus::Removed);

        $this->approvedContributions = [
            $this->stubContribution($alice, 250_000.0),
            $this->stubContribution($removedBob, 400_000.0),
        ];

        $resources = $this->listMembers();

        self::assertSame(
            [self::OWNER_MEMBER_ID, self::ALICE_MEMBER_ID, self::CARL_MEMBER_ID],
            array_map(static fn (ProjectParticipantResource $r): string => $r->id, $resources),
        );
        self::assertSame(['accepted', 'accepted', 'pending'], array_map(static fn (ProjectParticipantResource $r): string => $r->status, $resources));

        $aliceResource = $resources[1];
        self::assertSame('Alice', $aliceResource->characterName);
        self::assertSame(250_000.0, $aliceResource->totalContributionValue);
        self::assertSame(1, $aliceResource->contributionCount);
    }

    public function testListsAcceptedAndPendingMembersWithTheirApprovedContributions(): void
    {
        $this->addMembership(self::OWNER_MEMBER_ID, 'Owner Pilot', ParticipantRole::Owner, ParticipantStatus::Accepted, $this->owner);
        $alice = $this->addMembership(self::ALICE_MEMBER_ID, 'Alice', ParticipantRole::Admin, ParticipantStatus::Accepted);
        $this->addMembership(self::CARL_MEMBER_ID, 'Carl', ParticipantRole::Member, ParticipantStatus::Pending);

        $this->approvedContributions = [
            $this->stubContribution($alice, 250_000.0),
            $this->stubContribution($alice, 50_000.0),
        ];

        $resources = $this->listMembers();

        self::assertCount(3, $resources);
        self::assertSame(['owner', 'admin', 'member'], array_map(static fn (ProjectParticipantResource $r): string => $r->role, $resources));
        self::assertSame(300_000.0, $resources[1]->totalContributionValue);
        self::assertSame(2, $resources[1]->contributionCount);
        self::assertSame(0.0, $resources[2]->totalContributionValue);
        self::assertSame(0, $resources[2]->contributionCount);
    }

    #[Group('issue-2162')]
    public function testMemberTotalChargesOnlyTheRequiredShareOfStockDeclaredBeyondTheRequirement(): void
    {
        $this->addMembership(self::OWNER_MEMBER_ID, 'Owner Pilot', ParticipantRole::Owner, ParticipantStatus::Accepted, $this->owner);
        $alice = $this->addMembership(self::ALICE_MEMBER_ID, 'Alice', ParticipantRole::Admin, ParticipantStatus::Accepted);
        $line = (new IndustryProjectBomLine())->setRequiredQuantity(72);

        $this->approvedContributions = [
            (new IndustryProjectContribution())
                ->setMember($alice)
                ->setBomItem($line)
                ->setType(ContributionType::Material)
                ->setQuantity(300)
                ->setEstimatedValue(3_000_000.0),
        ];

        self::assertEqualsWithDelta(720_000.0, $this->listMembers()[1]->totalContributionValue, 0.001);
    }

    #[Group('issue-363')]
    public function testMemberCarryingAnApprovedContributionWithoutValueHasAnUnknownTotalWhileTheOthersKeepTheirs(): void
    {
        $this->addMembership(self::OWNER_MEMBER_ID, 'Owner Pilot', ParticipantRole::Owner, ParticipantStatus::Accepted, $this->owner);
        $alice = $this->addMembership(self::ALICE_MEMBER_ID, 'Alice', ParticipantRole::Admin, ParticipantStatus::Accepted);
        $carl = $this->addMembership(self::CARL_MEMBER_ID, 'Carl', ParticipantRole::Member, ParticipantStatus::Accepted);

        $this->approvedContributions = [
            $this->stubContribution($alice, 250_000.0),
            $this->stubContribution($carl, 120_000.0),
            $this->stubContribution($carl, null),
        ];

        $resources = $this->listMembers();

        self::assertSame(
            [0.0, 250_000.0, null, 0, 1, 2],
            [
                $resources[0]->totalContributionValue,
                $resources[1]->totalContributionValue,
                $resources[2]->totalContributionValue,
                $resources[0]->contributionCount,
                $resources[1]->contributionCount,
                $resources[2]->contributionCount,
            ],
        );
    }

    /**
     * @return ProjectParticipantResource[]
     */
    private function listMembers(): array
    {
        return $this->provider->provide(new GetCollection(), ['projectId' => $this->project->getId()->toRfc4122()]);
    }

    private function addMembership(
        string $memberId,
        string $characterName,
        ParticipantRole $role,
        ParticipantStatus $status,
        ?User $user = null,
    ): IndustryProjectParticipant {
        if ($user === null) {
            $character = $this->createStub(Character::class);
            $character->method('getName')->willReturn($characterName);
            $user = $this->createStub(User::class);
            $user->method('getMainCharacter')->willReturn($character);
        }

        $membership = new IndustryProjectParticipant();
        $membership->setUser($user);
        $membership->setRole($role);
        $membership->setStatus($status);
        (new \ReflectionProperty(IndustryProjectParticipant::class, 'id'))->setValue($membership, Uuid::fromString($memberId));
        $this->project->enrol($membership);

        $this->memberships[] = $membership;

        return $membership;
    }

    private function stubContribution(IndustryProjectParticipant $member, ?float $estimatedValue): IndustryProjectContribution&Stub
    {
        $contribution = $this->createStub(IndustryProjectContribution::class);
        $contribution->method('getMember')->willReturn($member);
        $contribution->method('getEstimatedValue')->willReturn($estimatedValue);

        return $contribution;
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
