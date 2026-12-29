<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectTemplate;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\MineralPlan;
use App\Enum\ProjectStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProject::class)]
#[Group('issue-1934')]
final class IndustryProjectCreationAndChoicesTest extends TestCase
{
    private const string MINERAL_PLAN_REFUSAL = 'The project is completed, the plan of its minerals can no longer be chosen';
    private const string CREATED_AT = '2026-12-01T08:00:00+00:00';

    public function testANewProjectHoldsItsOwnerAndNoTemplate(): void
    {
        $owner = new User();

        $project = new IndustryProject($owner);

        self::assertSame($owner, $project->getOwner());
        self::assertNull($project->getTemplate());
    }

    public function testANewProjectBuiltFromATemplateHoldsThatTemplate(): void
    {
        $owner = new User();
        $template = new IndustryProjectTemplate();

        $project = new IndustryProject($owner, $template);

        self::assertSame($owner, $project->getOwner());
        self::assertSame($template, $project->getTemplate());
    }

    public function testANewProjectHasAnInvitationCodeOfTenHexadecimalCharacters(): void
    {
        $project = new IndustryProject(new User());

        self::assertMatchesRegularExpression('/^[0-9a-f]{10}$/', $project->getShortLinkCode());
    }

    public function testTwoNewProjectsHaveDifferentInvitationCodes(): void
    {
        $first = new IndustryProject(new User());
        $second = new IndustryProject(new User());

        self::assertNotSame($first->getShortLinkCode(), $second->getShortLinkCode());
    }

    public function testTheInvitationCodeStaysTheSameWhateverHappensToTheProject(): void
    {
        $project = new IndustryProject(new User());
        $code = $project->getShortLinkCode();

        $project->rename('Ishtar batch')->chooseMineralPlan(MineralPlan::OreMix)->markUpdated($project->getCreatedAt()->modify('+1 hour'));

        self::assertSame($code, $project->getShortLinkCode());
    }

    public function testAMineralPlanCanBeChosenWhileTheProjectIsInProgress(): void
    {
        $project = $this->projectAt(ProjectStatus::InProgress);

        $returned = $project->chooseMineralPlan(MineralPlan::OreMix);

        self::assertSame($project, $returned);
        self::assertSame(MineralPlan::OreMix, $project->getMineralPlan());
    }

    public function testAMineralPlanCanBeChosenWhileTheProjectIsADraft(): void
    {
        $project = new IndustryProject(new User());

        $project->chooseMineralPlan(MineralPlan::OreMix);

        self::assertSame(MineralPlan::OreMix, $project->getMineralPlan());
    }

    public function testAMineralPlanCannotBeChosenOnACompletedProjectAndTheCurrentPlanIsKept(): void
    {
        $project = $this->projectAt(ProjectStatus::Completed);

        $refusal = $this->refusalOf(static fn (): IndustryProject => $project->chooseMineralPlan(MineralPlan::OreMix));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame(self::MINERAL_PLAN_REFUSAL, $refusal->getMessage());
        self::assertSame(MineralPlan::Minerals, $project->getMineralPlan());
    }

    public function testChoosingAnInventionInventorIsReadBackAndNullClearsIt(): void
    {
        $inventor = new Character();
        $project = new IndustryProject(new User());

        $returned = $project->chooseInventionInventor($inventor);

        self::assertSame($project, $returned);
        self::assertSame($inventor, $project->getInventionInventor());

        $project->chooseInventionInventor(null);

        self::assertNull($project->getInventionInventor());
    }

    public function testMarkingTheProjectUpdatedAtItsCreationInstantIsAccepted(): void
    {
        $project = $this->projectCreatedAt(self::CREATED_AT);
        $createdAt = new \DateTimeImmutable(self::CREATED_AT);

        $returned = $project->markUpdated($createdAt);

        self::assertSame($project, $returned);
        self::assertSame($createdAt, $project->getUpdatedAt());
    }

    public function testMarkingTheProjectUpdatedLaterThanItsCreationIsAccepted(): void
    {
        $project = $this->projectCreatedAt(self::CREATED_AT);
        $updatedAt = new \DateTimeImmutable('2026-12-02T09:30:00+00:00');

        $project->markUpdated($updatedAt);

        self::assertSame($updatedAt, $project->getUpdatedAt());
    }

    public function testMarkingTheProjectUpdatedOneSecondBeforeItsCreationIsRefusedAndTheValueIsKept(): void
    {
        $project = $this->projectCreatedAt(self::CREATED_AT);
        $previousUpdate = new \DateTimeImmutable('2026-12-03T09:30:00+00:00');
        $project->markUpdated($previousUpdate);
        $tooEarly = (new \DateTimeImmutable(self::CREATED_AT))->modify('-1 second');

        $refusal = $this->refusalOf(static fn (): IndustryProject => $project->markUpdated($tooEarly));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame($previousUpdate, $project->getUpdatedAt());
    }

    public function testAProjectNeverUpdatedHasNoUpdateInstantAfterARefusedMark(): void
    {
        $project = $this->projectCreatedAt(self::CREATED_AT);

        $refusal = $this->refusalOf(static fn (): IndustryProject => $project->markUpdated(new \DateTimeImmutable('2026-11-30T08:00:00+00:00')));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertNull($project->getUpdatedAt());
    }

    public function testTheFormerSettersOfTheAssociationsAndFieldsAreGone(): void
    {
        $formerMethods = ['setOwner', 'setTemplate', 'setShortLinkCode', 'setMineralPlan', 'setInventionInventor', 'setUpdatedAt'];

        $stillThere = array_values(array_filter($formerMethods, static fn (string $method): bool => method_exists(IndustryProject::class, $method)));

        self::assertSame([], $stillThere);
    }

    private function projectAt(ProjectStatus $status): IndustryProject
    {
        $project = new IndustryProject(new User());
        $completedAt = ProjectStatus::Completed === $status ? new \DateTimeImmutable('2026-12-10T12:00:00+00:00') : null;
        $project->changeLifecycle(ProjectLifecycle::reaching($status, $completedAt));

        return $project;
    }

    private function projectCreatedAt(string $createdAt): IndustryProject
    {
        $project = new IndustryProject(new User());
        (new \ReflectionProperty(IndustryProject::class, 'createdAt'))->setValue($project, new \DateTimeImmutable($createdAt));

        return $project;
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
