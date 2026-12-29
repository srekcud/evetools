<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectParticipant;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProject::class)]
#[Group('issue-1934')]
final class IndustryProjectEnrolmentTest extends TestCase
{
    private const string DUPLICATE_USER_REFUSAL = 'The user already takes part in the project';

    public function testEnrollingAParticipantAttachesItToTheProjectOnBothSides(): void
    {
        $project = new IndustryProject(new User());
        $participant = $this->participantOf(new User());

        $returned = $project->enrol($participant);

        self::assertSame($project, $returned);
        self::assertSame([$participant], $project->getMembers()->toArray());
        self::assertSame($project, $participant->getProject());
    }

    public function testEnrollingTheSameParticipantTwiceKeepsASingleParticipant(): void
    {
        $project = new IndustryProject(new User());
        $participant = $this->participantOf(new User());

        $project->enrol($participant)->enrol($participant);

        self::assertCount(1, $project->getMembers());
    }

    public function testEnrollingASecondParticipantOfTheSameUserIsRefusedAndLeavesItDetached(): void
    {
        $user = new User();
        $project = new IndustryProject(new User());
        $first = $this->participantOf($user);
        $second = $this->participantOf($user);
        $project->enrol($first);

        $refusal = $this->refusalOf(static fn (): IndustryProject => $project->enrol($second));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame(self::DUPLICATE_USER_REFUSAL, $refusal->getMessage());
        self::assertSame([$first], $project->getMembers()->toArray());
        self::assertFalse((new \ReflectionProperty(IndustryProjectParticipant::class, 'project'))->isInitialized($second));
    }

    public function testEnrollingParticipantsOfTwoDifferentUsersIsAccepted(): void
    {
        $project = new IndustryProject(new User());

        $project->enrol($this->participantOf(new User()))->enrol($this->participantOf(new User()));

        self::assertCount(2, $project->getMembers());
    }

    public function testEnrollingTwoParticipantsWithoutUserIsAccepted(): void
    {
        $project = new IndustryProject(new User());
        $firstDeleted = $this->deletedParticipant();
        $secondDeleted = $this->deletedParticipant();

        $project->enrol($firstDeleted)->enrol($secondDeleted);

        self::assertSame([$firstDeleted, $secondDeleted], $project->getMembers()->toArray());
    }

    public function testEnrollingAParticipantWithoutUserNextToOneOfAUserIsAccepted(): void
    {
        $project = new IndustryProject(new User());
        $project->enrol($this->participantOf(new User()));

        $project->enrol($this->deletedParticipant());

        self::assertCount(2, $project->getMembers());
    }

    public function testEnrollingTheOwnerMakesTheOwnerAnAcceptedOwnerParticipant(): void
    {
        $owner = new User();
        $project = new IndustryProject($owner);

        $project->enrolOwner();

        $ownerParticipant = $project->getOwnerParticipant();
        self::assertSame($owner, $ownerParticipant->getUser());
        self::assertSame(ParticipantRole::Owner, $ownerParticipant->getRole());
        self::assertSame(ParticipantStatus::Accepted, $ownerParticipant->getStatus());
        self::assertSame($project, $ownerParticipant->getProject());
    }

    public function testEnrollingTheOwnerTwiceIsRefusedAndKeepsASingleParticipant(): void
    {
        $project = new IndustryProject(new User());
        $project->enrolOwner();

        $refusal = $this->refusalOf(static fn (): IndustryProject => $project->enrolOwner());

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame(self::DUPLICATE_USER_REFUSAL, $refusal->getMessage());
        self::assertCount(1, $project->getMembers());
    }

    public function testTheFormerAddMemberIsGone(): void
    {
        self::assertFalse(method_exists(IndustryProject::class, 'addMember'));
    }

    private function participantOf(User $user): IndustryProjectParticipant
    {
        return (new IndustryProjectParticipant())
            ->setUser($user)
            ->setRole(ParticipantRole::Member)
            ->setStatus(ParticipantStatus::Accepted);
    }

    private function deletedParticipant(): IndustryProjectParticipant
    {
        $participant = $this->participantOf(new User());
        $participant->anonymize();

        return $participant;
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
