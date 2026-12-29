<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectParticipant;
use App\Entity\ProjectLifecycle;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Repository\IndustryProjectContributionRepository;
use App\Service\Industry\Project\ContainerStockState;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\StockNettedLines;
use App\Service\Industry\Project\UnclaimedStockLine;
use App\Service\Industry\Project\UnclaimedStockLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(UnclaimedStockLines::class)]
#[Group('issue-1051')]
final class UnclaimedStockLinesTest extends TestCase
{
    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int MEXALLON_TYPE_ID = 36;
    private const int HAMMERHEAD_TYPE_ID = 2185;

    public function testLinesWithUnclaimedStockAreListedWithTheirUnclaimedQuantity(): void
    {
        [$lines, $project, $tritanium] = $this->linesOf(ProjectStatus::InProgress, new ProjectLineFulfillments(ContainerStockState::Known, [self::TRITANIUM_TYPE_ID => 80, self::PYERITE_TYPE_ID => 40, self::MEXALLON_TYPE_ID => 0]), 30);

        $unclaimed = $lines->of($project);

        self::assertCount(1, $unclaimed);
        self::assertInstanceOf(UnclaimedStockLine::class, $unclaimed[0]);
        self::assertSame([$tritanium->getId()->toRfc4122(), self::TRITANIUM_TYPE_ID, 'Tritanium', 50], [$unclaimed[0]->bomLineId, $unclaimed[0]->typeId, $unclaimed[0]->typeName, $unclaimed[0]->quantity]);
    }

    public function testSellingProjectStillListsItsUnclaimedStock(): void
    {
        [$lines, $project] = $this->linesOf(ProjectStatus::Selling, new ProjectLineFulfillments(ContainerStockState::Known, [self::TRITANIUM_TYPE_ID => 80]), 0);

        self::assertCount(1, $lines->of($project));
    }

    public function testNothingIsListedOutsideTheInProgressAndSellingStatuses(): void
    {
        foreach ([ProjectStatus::Draft, ProjectStatus::Published, ProjectStatus::Completed] as $status) {
            [$lines, $project] = $this->linesOf($status, new ProjectLineFulfillments(ContainerStockState::Known, [self::TRITANIUM_TYPE_ID => 80]), 0);

            self::assertSame([], $lines->of($project), $status->value);
        }
    }

    public function testNothingIsListedWhenTheContainerStockIsUnknownOrThereIsNoContainer(): void
    {
        foreach ([new ProjectLineFulfillments(ContainerStockState::Unknown), ProjectLineFulfillments::none()] as $fulfillments) {
            [$lines, $project] = $this->linesOf(ProjectStatus::InProgress, $fulfillments, 0);

            self::assertSame([], $lines->of($project));
        }
    }

    public function testProductionJobsNeverCarryUnclaimedStock(): void
    {
        [$lines, $project] = $this->linesOf(ProjectStatus::InProgress, new ProjectLineFulfillments(ContainerStockState::Known, [self::HAMMERHEAD_TYPE_ID => 100]), 0, false);

        self::assertSame([], $lines->of($project));
    }

    public function testContainerStockIsNotReadOutsideTheInProgressAndSellingStatuses(): void
    {
        $containerFulfillment = $this->createMock(ProjectContainerFulfillment::class);
        $containerFulfillment->expects(self::never())->method('of');
        $contributions = $this->createMock(IndustryProjectContributionRepository::class);
        $contributions->expects(self::never())->method('sumClaimedMaterialQuantityByLine');
        $project = (new IndustryProject())->setOwner(new User())->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));

        self::assertSame([], (new UnclaimedStockLines($containerFulfillment, $contributions))->of($project));
    }

    public function testClaimedQuantitiesAreNotReadWithoutAReadableContainerStock(): void
    {
        $containerFulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $containerFulfillment->method('of')->willReturn(ProjectLineFulfillments::none());
        $contributions = $this->createMock(IndustryProjectContributionRepository::class);
        $contributions->expects(self::never())->method('sumClaimedMaterialQuantityByLine');
        $project = self::groupProject(ProjectStatus::InProgress);

        self::assertSame([], (new UnclaimedStockLines($containerFulfillment, $contributions))->of($project));
    }

    #[Group('issue-1770')]
    public function testASoloProjectNeverListsUnclaimedStockAndItsContainerIsNotRead(): void
    {
        $containerFulfillment = $this->createMock(ProjectContainerFulfillment::class);
        $containerFulfillment->expects(self::never())->method('of');
        $contributions = $this->createMock(IndustryProjectContributionRepository::class);
        $contributions->expects(self::never())->method('sumClaimedMaterialQuantityByLine');
        $project = (new IndustryProject())->setOwner(new User())->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $project->addBomItem($this->materialLine(self::TRITANIUM_TYPE_ID, 'Tritanium', 100));

        self::assertSame([], (new UnclaimedStockLines($containerFulfillment, $contributions))->of($project));
    }

    #[Group('issue-1770')]
    public function testAProjectWithAPendingOrRemovedParticipantIsStillSolo(): void
    {
        $owner = new User();
        $project = (new IndustryProject())->setOwner($owner)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        foreach ([ParticipantStatus::Pending, ParticipantStatus::Removed] as $status) {
            $project->addMember((new IndustryProjectParticipant())->setUser(new User())->setRole(ParticipantRole::Member)->setStatus($status));
        }
        $containerFulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $containerFulfillment->method('of')->willReturn(new ProjectLineFulfillments(ContainerStockState::Known, [self::TRITANIUM_TYPE_ID => 80]));
        $contributions = $this->createStub(IndustryProjectContributionRepository::class);
        $contributions->method('sumClaimedMaterialQuantityByLine')->willReturn([]);
        $project->addBomItem($this->materialLine(self::TRITANIUM_TYPE_ID, 'Tritanium', 100));

        self::assertSame([], (new UnclaimedStockLines($containerFulfillment, $contributions))->of($project));
    }

    #[Group('issue-1709')]
    public function testStockBeyondTheNetRequiredQuantityIsNotUnclaimed(): void
    {
        $project = self::groupProject(ProjectStatus::InProgress);
        $tritanium = $this->materialLine(self::TRITANIUM_TYPE_ID, 'Tritanium', 100);
        $pyerite = $this->materialLine(self::PYERITE_TYPE_ID, 'Pyerite', 40);
        $project->addBomItem($tritanium);
        $project->addBomItem($pyerite);
        $grossPlan = new Plan([], [self::TRITANIUM_TYPE_ID => new Quantity(100), self::PYERITE_TYPE_ID => new Quantity(40)], []);
        $nettedPlan = new Plan([], [self::TRITANIUM_TYPE_ID => new Quantity(60)], []);
        $containerFulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $containerFulfillment->method('of')->willReturn(new ProjectLineFulfillments(
            ContainerStockState::Known,
            [self::TRITANIUM_TYPE_ID => 80, self::PYERITE_TYPE_ID => 40],
            [],
            StockNettedLines::of([$tritanium, $pyerite], $grossPlan, $nettedPlan),
        ));
        $contributions = $this->createStub(IndustryProjectContributionRepository::class);
        $contributions->method('sumClaimedMaterialQuantityByLine')->willReturn([$tritanium->getId()->toRfc4122() => 30]);

        $unclaimed = (new UnclaimedStockLines($containerFulfillment, $contributions))->of($project);

        self::assertSame([[self::TRITANIUM_TYPE_ID, 30]], array_map(static fn (UnclaimedStockLine $line): array => [$line->typeId, $line->quantity], $unclaimed));
    }

    #[Group('issue-1748')]
    public function testOutputOfTheLinkedJobsOfAComponentLineIsNotUnclaimedStock(): void
    {
        [$lines, $project] = $this->componentLineProject(4, 120);

        self::assertSame([], $lines->of($project));
    }

    #[Group('issue-1748')]
    public function testOnlyTheStockBeyondTheOutputOfTheLinkedJobsIsUnclaimed(): void
    {
        [$lines, $project] = $this->componentLineProject(2, 100);

        $unclaimed = $lines->of($project);

        self::assertSame([[self::HAMMERHEAD_TYPE_ID, 40]], array_map(static fn (UnclaimedStockLine $line): array => [$line->typeId, $line->quantity], $unclaimed));
    }

    #[Group('issue-1748')]
    public function testComponentLineWithoutLinkedJobsStillListsItsContainerStock(): void
    {
        [$lines, $project] = $this->componentLineProject(0, 100);

        $unclaimed = $lines->of($project);

        self::assertSame([[self::HAMMERHEAD_TYPE_ID, 100]], array_map(static fn (UnclaimedStockLine $line): array => [$line->typeId, $line->quantity], $unclaimed));
    }

    /**
     * @return array{UnclaimedStockLines, IndustryProject}
     */
    private function componentLineProject(int $linkedRuns, int $containerQuantity): array
    {
        $project = self::groupProject(ProjectStatus::InProgress);
        $component = (new IndustryProjectBomLine())
            ->setTypeId(self::HAMMERHEAD_TYPE_ID)
            ->setTypeName('Hammerhead II')
            ->setRequiredQuantity(120)
            ->setRuns(4)
            ->setIsJob(true)
            ->setJobGroup('component')
            ->setActivityType('reaction');
        $project->addBomItem($component);
        if ($linkedRuns > 0) {
            $component->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(1)->setRuns($linkedRuns)->setStatus('delivered'));
        }

        $containerFulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $containerFulfillment->method('of')->willReturn(new ProjectLineFulfillments(ContainerStockState::Known, [self::HAMMERHEAD_TYPE_ID => $containerQuantity]));
        $contributions = $this->createStub(IndustryProjectContributionRepository::class);
        $contributions->method('sumClaimedMaterialQuantityByLine')->willReturn([]);

        return [new UnclaimedStockLines($containerFulfillment, $contributions), $project];
    }

    /**
     * @return array{UnclaimedStockLines, IndustryProject, IndustryProjectBomLine}
     */
    private function linesOf(ProjectStatus $status, ProjectLineFulfillments $fulfillments, int $claimedQuantityOfTritanium, bool $withMaterials = true): array
    {
        $project = self::groupProject($status);
        $tritanium = $this->materialLine(self::TRITANIUM_TYPE_ID, 'Tritanium', 100);
        $pyerite = $this->materialLine(self::PYERITE_TYPE_ID, 'Pyerite', 40);
        $mexallon = $this->materialLine(self::MEXALLON_TYPE_ID, 'Mexallon', 10);
        $hammerhead = (new IndustryProjectBomLine())->setTypeId(self::HAMMERHEAD_TYPE_ID)->setTypeName('Hammerhead II')->setRequiredQuantity(100)->setIsJob(true);
        foreach ($withMaterials ? [$tritanium, $pyerite, $mexallon, $hammerhead] : [$hammerhead] as $line) {
            $project->addBomItem($line);
        }

        $containerFulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $containerFulfillment->method('of')->willReturn($fulfillments);
        $contributions = $this->createStub(IndustryProjectContributionRepository::class);
        $contributions->method('sumClaimedMaterialQuantityByLine')->willReturn([
            $tritanium->getId()->toRfc4122() => $claimedQuantityOfTritanium,
            $pyerite->getId()->toRfc4122() => 40,
        ]);

        return [new UnclaimedStockLines($containerFulfillment, $contributions), $project, $tritanium];
    }

    private function materialLine(int $typeId, string $typeName, int $requiredQuantity): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())->setTypeId($typeId)->setTypeName($typeName)->setRequiredQuantity($requiredQuantity)->setIsJob(false);
    }

    private static function groupProject(ProjectStatus $status): IndustryProject
    {
        $project = (new IndustryProject())->setOwner(new User())->changeLifecycle(ProjectLifecycle::reaching($status));
        $project->addMember((new IndustryProjectParticipant())->setUser(new User())->setRole(ParticipantRole::Member)->setStatus(ParticipantStatus::Accepted));

        return $project;
    }
}
