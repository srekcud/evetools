<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProjectParticipant;
use App\Entity\IndustryProjectProduct;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

#[CoversClass(IndustryProject::class)]
#[Group('issue-362')]
final class IndustryProjectTest extends TestCase
{
    public function testOwnershipTransferredToAnAcceptedParticipantMakesHimTheOwnerAndGivesHimTheOwnerRole(): void
    {
        $formerOwner = new User();
        $newOwner = new User();
        $project = new IndustryProject($formerOwner);
        $participant = (new IndustryProjectParticipant())
            ->setUser($newOwner)
            ->setRole(ParticipantRole::Admin)
            ->setStatus(ParticipantStatus::Accepted);
        $project->enrol($participant);

        $project->transferOwnershipTo($participant);

        self::assertSame($newOwner, $project->getOwner());
        self::assertSame(ParticipantRole::Owner, $participant->getRole());
    }

    public function testNewProjectIsADraftWithAUuidV7AndItsOwnInvitationCodeOfTenHexadecimalCharacters(): void
    {
        $project = new IndustryProject(new User());
        $otherProject = new IndustryProject(new User());

        self::assertInstanceOf(UuidV7::class, $project->getId());
        self::assertSame(ProjectStatus::Draft, $project->getStatus());
        self::assertMatchesRegularExpression('/^[0-9a-f]{10}$/', $project->getShortLinkCode());
        self::assertMatchesRegularExpression('/^[0-9a-f]{10}$/', $otherProject->getShortLinkCode());
        self::assertNotSame($otherProject->getShortLinkCode(), $project->getShortLinkCode());
    }

    public function testNewProjectIsPrivateByDefaultAndItsPrivacyCanBeLifted(): void
    {
        $project = new IndustryProject(new User());
        self::assertTrue($project->isPrivate());

        $project->share();
        self::assertFalse($project->isPrivate());

        $project->makePrivate();
        self::assertTrue($project->isPrivate());
    }

    public function testProjectHasNoStepsAndDoesNotTakeItsProductFromItsFirstItem(): void
    {
        $project = new IndustryProject(new User());

        self::assertFalse(method_exists($project, 'getSteps'));
        self::assertFalse(method_exists($project, 'takeProductFromFirstItem'));
    }

    public function testProjectHasNoRoutePredicateToTellASoloProjectFromAGroupOne(): void
    {
        $project = new IndustryProject(new User());

        self::assertFalse(method_exists($project, 'isPlannedBySteps'));
        self::assertFalse(method_exists($project, 'isPlannedByStepsAndOwnedBy'));
    }

    #[Group('issue-1490')]
    public function testInventionSourcesByProductTypeIdListsOnlyTheProductsWithAChosenRelic(): void
    {
        $project = new IndustryProject(new User());
        $project->addProduct((new IndustryProjectProduct())->setTypeId(990_006)->setTypeName('Tactical Destroyer')->setInventionSourceTypeId(990_009));
        $project->addProduct((new IndustryProjectProduct())->setTypeId(990_008)->setTypeName('Subsystem'));

        self::assertSame([990_006 => 990_009], $project->inventionSourcesByProductTypeId());
    }
}
