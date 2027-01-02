<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectParticipant;
use App\Entity\User;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;

#[CoversClass(ProjectResourceMapper::class)]
#[Group('issue-329')]
final class ProjectResourceMapperPendingContributionTest extends TestCase
{
    private ProjectResourceMapper $mapper;
    private IndustryProject $project;
    private IndustryProjectParticipant $ownerMembership;
    private IndustryProjectParticipant $adminMembership;
    private IndustryProjectParticipant $plainMembership;

    protected function setUp(): void
    {
        $this->mapper = new ProjectResourceMapper(new ProjectRawMaterialSafetyMargins($this->createStub(IndustryUserSettingsRepository::class)));
        $this->project = (new IndustryProject(new User()))->rename('Sabre batch');
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($this->project, Uuid::v4());
        $this->ownerMembership = $this->membership(ParticipantRole::Owner, ParticipantStatus::Accepted);
        $this->adminMembership = $this->membership(ParticipantRole::Admin, ParticipantStatus::Accepted);
        $this->plainMembership = $this->membership(ParticipantRole::Member, ParticipantStatus::Accepted);
        $this->addContribution($this->plainMembership, ContributionStatus::Pending);
        $this->addContribution($this->plainMembership, ContributionStatus::Pending);
        $this->addContribution($this->plainMembership, ContributionStatus::Approved);
        $this->addContribution($this->adminMembership, ContributionStatus::Rejected);
        $this->addContribution($this->adminMembership, ContributionStatus::Pending);
    }

    public function testOwnerSeesEveryPendingContributionOfTheProject(): void
    {
        self::assertSame(3, $this->mapper->projectToResource($this->project, $this->ownerMembership)->pendingContributionCount);
    }

    public function testAdminSeesEveryPendingContributionOfTheProjectExceptHisOwn(): void
    {
        self::assertSame(2, $this->mapper->projectToResource($this->project, $this->adminMembership)->pendingContributionCount);
    }

    #[Group('issue-1021')]
    public function testOwnerWhoSubmittedThePendingContributionsWhileAnotherAdminCouldReviewSeesNoneToReview(): void
    {
        $owner = new User();
        $project = new IndustryProject($owner);
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($project, Uuid::v4());
        $ownerMembership = (new IndustryProjectParticipant())->setUser($owner)->setRole(ParticipantRole::Owner)->setStatus(ParticipantStatus::Accepted);
        $project->enrol($ownerMembership);
        $project->enrol((new IndustryProjectParticipant())->setUser(new User())->setRole(ParticipantRole::Admin)->setStatus(ParticipantStatus::Accepted));
        $this->contribute($project, $ownerMembership);
        $this->contribute($project, $ownerMembership);

        self::assertSame(0, $this->mapper->projectToResource($project, $ownerMembership)->pendingContributionCount);
    }

    #[Group('issue-1021')]
    public function testSoleReviewingOwnerSeesHisOwnPendingContributionsToReview(): void
    {
        $owner = new User();
        $project = new IndustryProject($owner);
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($project, Uuid::v4());
        $ownerMembership = (new IndustryProjectParticipant())->setUser($owner)->setRole(ParticipantRole::Owner)->setStatus(ParticipantStatus::Accepted);
        $project->enrol($ownerMembership);
        $this->contribute($project, $ownerMembership);

        self::assertSame(1, $this->mapper->projectToResource($project, $ownerMembership)->pendingContributionCount);
    }

    public function testOwnerOfAProjectWithoutPendingContributionSeesZero(): void
    {
        $project = new IndustryProject(new User());
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($project, Uuid::v4());
        $ownerMembership = (new IndustryProjectParticipant())->setUser(new User())->setRole(ParticipantRole::Owner)->setStatus(ParticipantStatus::Accepted);
        $project->enrol($ownerMembership);

        self::assertSame(0, $this->mapper->projectToResource($project, $ownerMembership)->pendingContributionCount);
    }

    public function testPlainMemberCannotReviewSoTheCountIsNotExposed(): void
    {
        self::assertNull($this->mapper->projectToResource($this->project, $this->plainMembership)->pendingContributionCount);
    }

    public function testPendingMembershipOfAnAdminRoleDoesNotExposeTheCount(): void
    {
        $pendingAdmin = $this->membership(ParticipantRole::Admin, ParticipantStatus::Pending);

        self::assertNull($this->mapper->projectToResource($this->project, $pendingAdmin)->pendingContributionCount);
    }

    public function testViewerWithoutMembershipDoesNotSeeTheCount(): void
    {
        self::assertNull($this->mapper->projectToResource($this->project, null)->pendingContributionCount);
    }

    public function testApprovedContributionValueIsStillComputedForTheOwner(): void
    {
        $this->addContribution($this->plainMembership, ContributionStatus::Approved);

        self::assertSame(2.0 * 1_000.0, $this->mapper->projectToResource($this->project, $this->ownerMembership)->approvedContributionValue);
    }

    #[Group('issue-1008')]
    public function testContributionsCountCoversEveryStatusForAReviewer(): void
    {
        self::assertSame(5, $this->mapper->projectToResource($this->project, $this->ownerMembership)->contributionsCount);
    }

    #[Group('issue-1008')]
    public function testContributionsCountIsExposedToAPlainMemberWhoCannotReview(): void
    {
        self::assertSame(5, $this->mapper->projectToResource($this->project, $this->plainMembership)->contributionsCount);
    }

    #[Group('issue-1008')]
    public function testContributionsCountIsZeroForAProjectWithoutContribution(): void
    {
        $project = new IndustryProject(new User());
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($project, Uuid::v4());
        $ownerMembership = (new IndustryProjectParticipant())->setUser(new User())->setRole(ParticipantRole::Owner)->setStatus(ParticipantStatus::Accepted);
        $project->enrol($ownerMembership);

        self::assertSame(0, $this->mapper->projectToResource($project, $ownerMembership)->contributionsCount);
    }

    #[Group('issue-1008')]
    public function testPrecomputedContributionsCountIsUsedAsIs(): void
    {
        $resource = $this->mapper->projectToResource($this->project, $this->plainMembership, null, null, false, 12);

        self::assertSame(12, $resource->contributionsCount);
    }

    private function membership(ParticipantRole $role, ParticipantStatus $status): IndustryProjectParticipant
    {
        $membership = (new IndustryProjectParticipant())->setUser(new User())->setRole($role)->setStatus($status);
        $this->project->enrol($membership);

        return $membership;
    }

    private function contribute(IndustryProject $project, IndustryProjectParticipant $member): void
    {
        $project->receiveContribution(
            (new IndustryProjectContribution())
                ->setMember($member)
                ->setType(ContributionType::Material)
                ->setQuantity(1)
                ->setEstimatedValue(1_000.0)
                ->setStatus(ContributionStatus::Pending),
        );
    }

    private function addContribution(IndustryProjectParticipant $member, ContributionStatus $status): void
    {
        $this->project->receiveContribution(
            (new IndustryProjectContribution())
                ->setMember($member)
                ->setType(ContributionType::Material)
                ->setQuantity(1)
                ->setEstimatedValue(1_000.0)
                ->setStatus($status),
        );
    }
}
