<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectWorkStationChoices;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectWorkStationChoices::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1540')]
final class ProjectWorkStationChoicesTest extends TestCase
{
    use BuildsWorkStationChoices;

    private IndustryProjectService&MockObject $projectService;
    private ProjectWorkStationChoices $choices;
    private IndustryProject $project;
    private User $owner;

    protected function setUp(): void
    {
        $this->owner = new User();
        $this->project = (new IndustryProject())->setOwner($this->owner)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $this->projectService = $this->createMock(IndustryProjectService::class);
        $this->choices = $this->workStationChoicesOver($this->projectService);
    }

    public function testApplyStoresTheStationWithItsRecommendationWithoutRebuildingTheBomAndSaysItChanged(): void
    {
        $this->projectService->expects($this->never())->method('buildBom');

        $changed = $this->choices->apply($this->project, [self::COMPONENTS_WORK => self::RIGGED_STRUCTURE_ID]);

        self::assertTrue($changed);
        self::assertSame(self::RIGGED_STRUCTURE_ID, $this->project->getWorkStations()[self::COMPONENTS_WORK]['structureId']);
    }

    public function testApplyOfTheStationAlreadyStoredChangesNothingAndSaysSo(): void
    {
        $this->storeTheStation(self::WORKSHOP_STRUCTURE_ID);
        $stored = $this->project->getWorkStations();
        $this->projectService->expects($this->never())->method('buildBom');

        $changed = $this->choices->apply($this->project, [self::COMPONENTS_WORK => self::WORKSHOP_STRUCTURE_ID]);

        self::assertFalse($changed);
        self::assertSame($stored, $this->project->getWorkStations());
    }

    public function testApplyOfTheStationAlreadyStoredReadsNoPlanAndAdvisesNothing(): void
    {
        $this->storeTheStation(self::WORKSHOP_STRUCTURE_ID);
        $this->projectService->expects($this->never())->method('planOf');
        $this->projectService->expects($this->never())->method('structuresOf');

        self::assertFalse($this->choices->apply($this->project, [self::COMPONENTS_WORK => self::WORKSHOP_STRUCTURE_ID]));
    }

    public function testApplyOfNullForAWorkTypeWithoutStoredStationReadsNoPlan(): void
    {
        $this->projectService->expects($this->never())->method('planOf');

        self::assertFalse($this->choices->apply($this->project, [self::COMPONENTS_WORK => null]));
    }

    public function testApplyOfNoRequestAtAllChangesNothingAndReadsNoPlan(): void
    {
        $this->projectService->expects($this->never())->method('planOf');
        $this->projectService->expects($this->never())->method('buildBom');

        self::assertFalse($this->choices->apply($this->project, []));
    }

    public function testApplyOfNullRemovesTheStoredStationAndSaysItChanged(): void
    {
        $this->storeTheStation(self::WORKSHOP_STRUCTURE_ID);

        $changed = $this->choices->apply($this->project, [self::COMPONENTS_WORK => null]);

        self::assertTrue($changed);
        self::assertSame([], $this->project->getWorkStations());
    }

    public function testApplyOfAStructureOfAnotherOwnerIsRefusedAndStoresNothing(): void
    {
        $this->projectService->expects($this->never())->method('buildBom');

        try {
            $this->choices->apply($this->project, [self::COMPONENTS_WORK => 'Z']);
            self::fail('A structure that is not one of the owner structures must be refused');
        } catch (\InvalidArgumentException $refusal) {
            self::assertSame('The structure is not one of the structures of the owner of the project.', $refusal->getMessage());
        }

        self::assertSame([], $this->project->getWorkStations());
    }

    public function testChangeRebuildsTheBomOnceWhenAStationChangedRefusingToDropWorkedLinesOutsideTheDraft(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->projectService->expects($this->once())->method('buildBom')->with($this->project, $this->owner, true);

        $this->choices->change($this->project, [self::COMPONENTS_WORK => self::RIGGED_STRUCTURE_ID]);

        self::assertSame(self::RIGGED_STRUCTURE_ID, $this->project->getWorkStations()[self::COMPONENTS_WORK]['structureId']);
    }

    public function testChangeDoesNotRebuildTheBomWhenNothingChanged(): void
    {
        $this->storeTheStation(self::RIGGED_STRUCTURE_ID);
        $this->projectService->expects($this->never())->method('buildBom');

        $this->choices->change($this->project, [self::COMPONENTS_WORK => self::RIGGED_STRUCTURE_ID]);
    }

    public function testChangeRestoresTheStationsWhenTheBomCannotBeRebuilt(): void
    {
        $this->projectService->method('buildBom')->willThrowException(new \RuntimeException('The production plan has 301 BOM lines, above the limit of 300 BOM lines per project.'));

        try {
            $this->choices->change($this->project, [self::COMPONENTS_WORK => self::RIGGED_STRUCTURE_ID]);
            self::fail('A rebuild that fails must be refused');
        } catch (\InvalidArgumentException $refusal) {
            self::assertSame('The production plan has 301 BOM lines, above the limit of 300 BOM lines per project.', $refusal->getMessage());
        }

        self::assertSame([], $this->project->getWorkStations());
    }

    private function storeTheStation(string $structureId): void
    {
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withWorkStations([self::COMPONENTS_WORK => ['structureId' => $structureId, 'recommendedStructureId' => null]]));
    }
}
