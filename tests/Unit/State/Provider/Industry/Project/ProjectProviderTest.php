<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Get;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectParticipant;
use App\Entity\User;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Service\Account\AuthenticatedUser;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\State\Provider\Industry\Project\ProjectProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Uid\Uuid;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;
use App\Repository\IndustryUserSettingsRepository;

#[CoversClass(ProjectProvider::class)]
class ProjectProviderTest extends TestCase
{
    use GroupProjectAccessProfiles;

    private Security&Stub $security;
    private ProjectProvider $provider;

    protected function setUp(): void
    {
        $this->createSabreBatch();
        $this->security = $this->createStub(Security::class);
        $memberRepository = $this->sabreBatchMemberRepository();

        $this->provider = new ProjectProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            $memberRepository,
            new ProjectAccessChecker($memberRepository),
            new ProjectResourceMapper(),
            new ProjectRawMaterialSafetyMargins($this->createStub(IndustryUserSettingsRepository::class)));
    }

    public function testAcceptedMemberFromAnotherCorporationSeesProjectWithHisRole(): void
    {
        $this->actAs($this->sabreBatchMember(self::FOREIGN_CORPORATION_ID, ParticipantRole::Admin, ParticipantStatus::Accepted));

        $resource = $this->provider->provide(new Get(), ['id' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame('Sabre batch', $resource->name);
        self::assertSame('admin', $resource->myRole);
    }

    public function testRemovedMemberFromAnotherCorporationIsDenied(): void
    {
        $this->actAs($this->sabreBatchMember(self::FOREIGN_CORPORATION_ID, ParticipantRole::Member, ParticipantStatus::Removed));

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('You do not have access to this project');

        $this->provider->provide(new Get(), ['id' => $this->sabreBatch->getId()->toRfc4122()]);
    }

    public function testRemovedMemberFromOwnerCorporationIsDenied(): void
    {
        $this->actAs($this->sabreBatchMember(self::OWNER_CORPORATION_ID, ParticipantRole::Admin, ParticipantStatus::Removed));

        self::assertSame(self::NO_ACCESS, $this->readSabreBatch($this->sabreBatch->getId()));
    }

    public function testAcceptedMemberSeesAcceptedStatus(): void
    {
        $this->actAs($this->sabreBatchMember(self::FOREIGN_CORPORATION_ID, ParticipantRole::Member, ParticipantStatus::Accepted));

        $resource = $this->provider->provide(new Get(), ['id' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame('accepted', $resource->myStatus);
    }

    public function testCorpmateOfTheOwnerWhoIsNotAMemberIsDenied(): void
    {
        $this->actAs($this->userOfCorporation(self::OWNER_CORPORATION_ID));

        self::assertSame(self::NO_ACCESS, $this->readSabreBatch($this->sabreBatch->getId()));
    }

    public function testAcceptedAdminOfAnotherProjectFromTheOwnerCorporationIsDeniedThisProject(): void
    {
        $this->actAs($this->sabreBatchMemberOfAnotherProject(self::OWNER_CORPORATION_ID, ParticipantRole::Admin, ParticipantStatus::Accepted));

        self::assertSame(self::NO_ACCESS, $this->readSabreBatch($this->sabreBatch->getId()));
    }

    public static function projectReadMatrix(): iterable
    {
        yield 'A1 owner' => [self::OWNER, 'Sabre batch owner/accepted'];
        yield 'A2 accepted admin' => [self::ACCEPTED_ADMIN, 'Sabre batch admin/accepted'];
        yield 'A3 accepted member' => [self::ACCEPTED_MEMBER, 'Sabre batch member/accepted'];
        yield 'A4 pending member' => [self::PENDING_MEMBER, self::NO_ACCESS];
        yield 'A5 owner corporation without membership' => [self::OWNER_CORPORATION_NON_MEMBER, self::NO_ACCESS];
        yield 'A6 owner corporation pending member' => [self::OWNER_CORPORATION_PENDING_MEMBER, self::NO_ACCESS];
        yield 'A7 owner corporation removed former admin' => [self::OWNER_CORPORATION_REMOVED_FORMER_ADMIN, self::NO_ACCESS];
        yield 'A8 removed member' => [self::REMOVED_MEMBER, self::NO_ACCESS];
        yield 'A9 stranger' => [self::STRANGER, self::NO_ACCESS];
        yield 'A10 user without corporation' => [self::USER_WITHOUT_CORPORATION, self::NO_ACCESS];
        yield 'A12 accepted admin of a completed project' => [self::ACCEPTED_ADMIN_OF_COMPLETED_PROJECT, 'Sabre batch admin/accepted'];
        yield 'A13 stranger to a completed project' => [self::STRANGER_TO_COMPLETED_PROJECT, self::NO_ACCESS];
    }

    #[DataProvider('projectReadMatrix')]
    public function testProjectIsReadByTheOwnerAndAcceptedMembersOnlyWithTheirRoleAndStatus(string $profile, string $expectedOutcome): void
    {
        $this->actAs($this->userWithProfile($profile));

        self::assertSame($expectedOutcome, $this->readSabreBatch($this->sabreBatch->getId()));
    }

    public function testUnknownProjectIsNotFoundBeforeAnyAccessCheck(): void
    {
        $this->actAs($this->userOfCorporation(self::FOREIGN_CORPORATION_ID));

        self::assertSame(self::PROJECT_NOT_FOUND, $this->readSabreBatch(Uuid::v4()));
    }

    public function testMissingUserIsUnauthorized(): void
    {
        $this->security->method('getUser')->willReturn(null);

        self::assertSame(self::UNAUTHORIZED, $this->readSabreBatch($this->sabreBatch->getId()));
    }

    public function testOwnerWithoutCorporationNorMembershipReadsHisProjectByIdentity(): void
    {
        $this->sabreBatchMemberships = [];
        $this->createSabreBatch(ownerCorporationId: null, withOwnerMembership: false);
        $this->actAs($this->sabreBatchOwner);

        self::assertSame('Sabre batch -/-', $this->readSabreBatch($this->sabreBatch->getId()));
    }

    #[Group('issue-156')]
    public function testProjectIsReadWithTheValueOfItsApprovedContributionsAndItsBomValueAndProgress(): void
    {
        $viewer = $this->userWithProfile(self::ACCEPTED_MEMBER);
        $this->actAs($viewer);
        $admin = $this->addSabreBatchMembership($this->userOfCorporation(self::FOREIGN_CORPORATION_ID), ParticipantRole::Admin, ParticipantStatus::Accepted);
        $this->addSabreBatchContribution($admin, ContributionType::Material, 1_000_000.0, ContributionStatus::Approved);
        $this->addSabreBatchContribution($admin, ContributionType::LineRental, 250_000.0, ContributionStatus::Approved);
        $this->addSabreBatchContribution($admin, ContributionType::Material, 500_000.0, ContributionStatus::Pending);
        $this->addSabreBatchContribution($admin, ContributionType::JobInstall, 100_000.0, ContributionStatus::Rejected);
        $this->addSabreBatchMaterial(34, estimatedPrice: 4.0, requiredQuantity: 1_000_000, fulfilledQuantity: 400_000);
        $this->addSabreBatchMaterial(35, estimatedPrice: 10.0, requiredQuantity: 200_000, fulfilledQuantity: 250_000);

        $resource = $this->provider->provide(new Get(), ['id' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame(
            [1_250_000.0, 6_000_000.0, 70.0],
            [$resource->approvedContributionValue, $resource->totalBomValue, $resource->fulfillmentPercent],
        );
    }

    private function addSabreBatchContribution(IndustryProjectParticipant $member, ContributionType $type, float $estimatedValue, ContributionStatus $status): void
    {
        $this->sabreBatch->receiveContribution(
            (new IndustryProjectContribution())
                ->setMember($member)
                ->setType($type)
                ->setQuantity(1)
                ->setEstimatedValue($estimatedValue)
                ->setStatus($status),
        );
    }

    private function addSabreBatchMaterial(int $typeId, float $estimatedPrice, int $requiredQuantity, int $fulfilledQuantity): void
    {
        $this->sabreBatch->addBomLine(
            (new IndustryProjectBomLine())
                ->setTypeId($typeId)
                ->setTypeName(sprintf('Material %d', $typeId))
                ->setRequiredQuantity($requiredQuantity)
                ->setFulfilledQuantity($fulfilledQuantity)
                ->setEstimatedPrice($estimatedPrice),
        );
    }

    private function actAs(User $user): void
    {
        $this->security->method('getUser')->willReturn($user);
    }

    private function readSabreBatch(Uuid $projectId): string
    {
        return $this->outcomeOf(function () use ($projectId): string {
            $resource = $this->provider->provide(new Get(), ['id' => $projectId->toRfc4122()]);

            return sprintf('%s %s/%s', $resource->name, $resource->myRole ?? '-', $resource->myStatus ?? '-');
        });
    }
}
