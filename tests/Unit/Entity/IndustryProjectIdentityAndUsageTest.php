<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Entity\ProjectIdentity;
use App\Entity\ProjectLifecycle;
use App\Entity\ProjectUsage;
use App\Entity\User;
use App\Enum\ProjectStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProject::class)]
#[Group('issue-1934')]
final class IndustryProjectIdentityAndUsageTest extends TestCase
{
    private const int NOMAD = 34_328;
    private const string PERSONAL_USE_REFUSAL = 'Personal use is chosen when the project is created';

    public function testANewProjectIsUnnamedPrivateAndNotForPersonalUse(): void
    {
        $project = new IndustryProject(new User());

        self::assertNull($project->getName());
        self::assertNull($project->getNotes());
        self::assertTrue($project->isPrivate());
        self::assertFalse($project->isPersonalUse());
        self::assertNull($project->getIdentity()->getName());
        self::assertTrue($project->getUsage()->isPrivate());
        self::assertFalse($project->getUsage()->isPersonalUse());
    }

    public function testRenamingTrimsTheNameAndReturnsTheProject(): void
    {
        $project = new IndustryProject(new User());

        $returned = $project->rename('  Ishtar batch ');

        self::assertSame($project, $returned);
        self::assertSame('Ishtar batch', $project->getName());
        self::assertSame('Ishtar batch', $project->getIdentity()->getName());
    }

    public function testRenamingToABlankNameGivesNoName(): void
    {
        $project = (new IndustryProject(new User()))->rename('Ishtar batch');

        $project->rename('   ');

        self::assertNull($project->getName());
    }

    public function testRenamingTo256CharactersIsRefusedAndKeepsTheCurrentName(): void
    {
        $project = (new IndustryProject(new User()))->rename('Ishtar batch');

        $refusal = $this->refusalOf(static fn (): IndustryProject => $project->rename(str_repeat('a', 256)));

        self::assertInstanceOf(\InvalidArgumentException::class, $refusal);
        self::assertSame('Ishtar batch', $project->getName());
    }

    public function testRenamingTo255CharactersIsAccepted(): void
    {
        $name = str_repeat('a', 255);

        $project = (new IndustryProject(new User()))->rename($name);

        self::assertSame($name, $project->getName());
    }

    public function testRenamingKeepsTheNotes(): void
    {
        $project = (new IndustryProject(new User()))->writeNotes("Keep\nfuel");

        $project->rename('Ishtar batch');

        self::assertSame("Keep\nfuel", $project->getNotes());
        self::assertSame("Keep\nfuel", $project->getIdentity()->getNotes());
    }

    public function testWritingNotesKeepsTheNameAndReturnsTheProject(): void
    {
        $project = (new IndustryProject(new User()))->rename('Ishtar batch');

        $returned = $project->writeNotes("Keep\nfuel");

        self::assertSame($project, $returned);
        self::assertSame('Ishtar batch', $project->getName());
        self::assertSame("Keep\nfuel", $project->getNotes());
    }

    public function testWritingEmptyNotesGivesNoNotes(): void
    {
        $project = (new IndustryProject(new User()))->writeNotes('Keep fuel');

        $project->writeNotes('');

        self::assertNull($project->getNotes());
    }

    public function testSharingAProjectMakesItNotPrivateAndMakingItPrivateAgainRestoresIt(): void
    {
        $project = new IndustryProject(new User());

        $returnedBySharing = $project->share();
        $isPrivateWhenShared = $project->isPrivate();
        $returnedByMakingPrivate = $project->makePrivate();

        self::assertSame($project, $returnedBySharing);
        self::assertFalse($isPrivateWhenShared);
        self::assertSame($project, $returnedByMakingPrivate);
        self::assertTrue($project->isPrivate());
    }

    public function testSharingAProjectLeavesItsPersonalUseAlone(): void
    {
        $project = (new IndustryProject(new User()))->intendForPersonalUse();

        $project->share();

        self::assertFalse($project->isPrivate());
        self::assertTrue($project->isPersonalUse());
    }

    public function testADraftProjectCanBeIntendedForPersonalUse(): void
    {
        $project = new IndustryProject(new User());

        $returned = $project->intendForPersonalUse();

        self::assertSame($project, $returned);
        self::assertTrue($project->isPersonalUse());
        self::assertTrue($project->getUsage()->isPersonalUse());
    }

    public function testAProjectInProgressCannotBeIntendedForPersonalUseAnymore(): void
    {
        $project = (new IndustryProject(new User()))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));

        $refusal = $this->refusalOf(static fn (): IndustryProject => $project->intendForPersonalUse());

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame(self::PERSONAL_USE_REFUSAL, $refusal->getMessage());
        self::assertFalse($project->isPersonalUse());
        self::assertFalse($project->getUsage()->isPersonalUse());
    }

    public function testAPersonalUseProjectInProgressCompletesDirectlyFromItsUsage(): void
    {
        $completedAt = new \DateTimeImmutable('2026-12-29T10:00:00+00:00');
        $project = (new IndustryProject(new User()))
            ->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress))
            ->changeUsage(ProjectUsage::reaching(true, true));

        $project->advanceTo(ProjectStatus::Completed, $completedAt);

        self::assertSame(ProjectStatus::Completed, $project->getStatus());
        self::assertSame($completedAt, $project->getCompletedAt());
    }

    public function testAProjectInProgressWithoutPersonalUseCannotCompleteDirectly(): void
    {
        $project = (new IndustryProject(new User()))
            ->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress))
            ->changeUsage(ProjectUsage::reaching(true, false));

        $refusal = $this->refusalOf(static fn (): IndustryProject => $project->advanceTo(ProjectStatus::Completed, new \DateTimeImmutable('2026-12-29T10:00:00+00:00')));

        self::assertInstanceOf(\DomainException::class, $refusal);
        self::assertSame(ProjectStatus::InProgress, $project->getStatus());
    }

    public function testChangingTheUsageRestoresAKnownStateOnAnEngagedProject(): void
    {
        $project = (new IndustryProject(new User()))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));

        $returned = $project->changeUsage(ProjectUsage::reaching(false, true));

        self::assertSame($project, $returned);
        self::assertFalse($project->isPrivate());
        self::assertTrue($project->isPersonalUse());
        self::assertSame(ProjectStatus::InProgress, $project->getStatus());
    }

    public function testChangingTheIdentityRestoresAKnownNameAndNotes(): void
    {
        $project = (new IndustryProject(new User()))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $identity = ProjectIdentity::unnamed()->renamed('Ishtar batch')->withNotes("Keep\nfuel");

        $returned = $project->changeIdentity($identity);

        self::assertSame($project, $returned);
        self::assertSame('Ishtar batch', $project->getName());
        self::assertSame("Keep\nfuel", $project->getNotes());
        self::assertSame($identity, $project->getIdentity());
    }

    public function testTheDisplayNameIsDerivedFromTheProductsWhenTheNameIsBlank(): void
    {
        $project = (new IndustryProject(new User()))->rename('   ');
        $this->product($project, self::NOMAD, 'Nomad', 3);

        self::assertSame('3x Nomad', $project->getDisplayName());
    }

    public function testTheDisplayNameIsTheTrimmedNameWhenTheProjectIsNamed(): void
    {
        $project = (new IndustryProject(new User()))->rename('  Ishtar batch ');
        $this->product($project, self::NOMAD, 'Nomad', 3);

        self::assertSame('Ishtar batch', $project->getDisplayName());
    }

    private function product(IndustryProject $project, int $typeId, string $typeName, int $runs): void
    {
        $project->addProduct((new IndustryProjectProduct())->setTypeId($typeId)->setTypeName($typeName)->setRuns($runs));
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
