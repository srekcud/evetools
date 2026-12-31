<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\User;
use App\Industry\Application\PlannedProduction;
use App\Repository\IndustryProjectBomLineRepository;
use App\Service\Industry\Project\ContainerStockState;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectContainerService;
use App\Service\Industry\Project\ProjectContainerStock;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\ProjectStockNetting;
use App\Service\Industry\Project\StartedJobConsumption;
use App\Service\Industry\Project\StartedJobConsumptionReader;
use App\Service\Memory\ReadScopeMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectStockNetting::class)]
#[CoversClass(ProjectContainerFulfillment::class)]
#[Group('issue-1709')]
final class ProjectStockNettingTest extends TestCase
{
    use BuildsLaunchedJobNeeds;
    use BuildsStockNettingPlans;

    private const int CRYSTALLITE_ALLOY = 16_670;
    private const int CRYSTALLITE_ALLOY_PER_RUN = 200;
    private const int PLATINUM_TECHNITE = 16_662;
    private const int PLATINUM_TECHNITE_PER_RUN = 300;
    private const int COBALT = 16_640;
    private const int CADMIUM = 16_643;

    private IndustryProject $project;
    private IndustryProjectBomLine $crystalliteAlloy;
    private IndustryProjectBomLine $cobalt;
    private IndustryProjectBomLine $cadmium;

    protected function setUp(): void
    {
        $this->project = new IndustryProject(new User());
        $this->crystalliteAlloy = (new IndustryProjectBomLine())->setTypeId(self::CRYSTALLITE_ALLOY)->setTypeName('Crystallite Alloy')->setIsJob(true)->setJobGroup('component')->setActivityType('reaction')->setRuns(5)->setRequiredQuantity(1_000);
        $this->cobalt = (new IndustryProjectBomLine())->setTypeId(self::COBALT)->setTypeName('Cobalt')->setIsJob(false)->setRequiredQuantity(500);
        $this->cadmium = (new IndustryProjectBomLine())->setTypeId(self::CADMIUM)->setTypeName('Cadmium')->setIsJob(false)->setRequiredQuantity(450);
        $this->project->addBomLine($this->crystalliteAlloy);
        $this->project->addBomLine($this->cobalt);
        $this->project->addBomLine($this->cadmium);
    }

    public function testContainerStockOfAnIntermediateAsksTheNetPlanWithThatStockAndReducesTheLines(): void
    {
        $projectService = $this->createMock(IndustryProjectService::class);
        $projectService->method('planOf')->willReturn($this->grossPlannedProduction());
        $projectService->expects(self::once())->method('planWithIntermediateStockOf')
            ->with($this->project, $this->project->getOwner(), [self::CRYSTALLITE_ALLOY => 600])
            ->willReturn(new PlannedProduction(self::planOf([self::CRYSTALLITE_ALLOY => self::intermediateOf(1_000, 600, self::CRYSTALLITE_ALLOY_PER_RUN, [self::reactionJobOf(self::CRYSTALLITE_ALLOY, 2)])], [self::COBALT => 200, self::CADMIUM => 180]), []));

        $fulfillments = $this->fulfillmentsOf($projectService, [self::CRYSTALLITE_ALLOY => 600, self::COBALT => 50]);

        self::assertSame(
            [2, 1_000, 200, 180],
            [$fulfillments->runsOf($this->crystalliteAlloy), $fulfillments->requiredOf($this->crystalliteAlloy), $fulfillments->requiredOf($this->cobalt), $fulfillments->requiredOf($this->cadmium)],
        );
    }

    public function testNetPlanThatCannotBeComputedKeepsThePersistedFigures(): void
    {
        $projectService = $this->createMock(IndustryProjectService::class);
        $projectService->method('planOf')->willReturn($this->grossPlannedProduction());
        $projectService->expects(self::once())->method('planWithIntermediateStockOf')->willThrowException(new \RuntimeException('No blueprint or reaction found for product type ID '.self::CRYSTALLITE_ALLOY));

        $fulfillments = $this->fulfillmentsOf($projectService, [self::CRYSTALLITE_ALLOY => 600]);

        self::assertSame(
            [5, 1_000, 500, 450],
            [$fulfillments->runsOf($this->crystalliteAlloy), $fulfillments->requiredOf($this->crystalliteAlloy), $fulfillments->requiredOf($this->cobalt), $fulfillments->requiredOf($this->cadmium)],
        );
    }

    public function testGrossPlanThatCannotBeComputedKeepsThePersistedFiguresWithoutAskingTheNetPlan(): void
    {
        $projectService = $this->createMock(IndustryProjectService::class);
        $projectService->method('planOf')->willThrowException(new \RuntimeException('No blueprint or reaction found for product type ID '.self::CRYSTALLITE_ALLOY));
        $projectService->expects(self::never())->method('planWithIntermediateStockOf');

        $fulfillments = $this->fulfillmentsOf($projectService, [self::CRYSTALLITE_ALLOY => 600]);

        self::assertSame([5, 1_000, 500], [$fulfillments->runsOf($this->crystalliteAlloy), $fulfillments->requiredOf($this->crystalliteAlloy), $fulfillments->requiredOf($this->cobalt)]);
    }

    public function testContainerWithoutStockOfAnyIntermediateNeverAsksAPlan(): void
    {
        $projectService = $this->createMock(IndustryProjectService::class);
        $projectService->expects(self::never())->method('planOf');
        $projectService->expects(self::never())->method('planWithIntermediateStockOf');

        $fulfillments = $this->fulfillmentsOf($projectService, [self::COBALT => 300, self::CADMIUM => 450]);

        self::assertSame([5, 1_000, 500, 300], [$fulfillments->runsOf($this->crystalliteAlloy), $fulfillments->requiredOf($this->crystalliteAlloy), $fulfillments->requiredOf($this->cobalt), $fulfillments->fulfilledOf($this->cobalt)]);
    }

    public function testUnreadableContainerNeverAsksTheStockNetting(): void
    {
        $stockNetting = $this->createMock(ProjectStockNetting::class);
        $stockNetting->expects(self::never())->method('of');

        $fulfillments = (new ProjectContainerFulfillment(
            $this->containerServiceAnswering(new ProjectContainerStock('no_director')),
            $this->readerOfNoStartedJob(),
            new ReadScopeMemory(),
            $stockNetting,
        ))->of($this->project);

        self::assertSame([5, 1_000], [$fulfillments->runsOf($this->crystalliteAlloy), $fulfillments->requiredOf($this->crystalliteAlloy)]);
    }

    public function testExternalStockIsTheContainerPlusTheConsumedQuantityMinusTheOutputOfTheDeliveredRuns(): void
    {
        $platinumTechnite = (new IndustryProjectBomLine())->setTypeId(self::PLATINUM_TECHNITE)->setTypeName('Platinum Technite')->setIsJob(true)->setJobGroup('component')->setActivityType('reaction')->setRuns(2)->setRequiredQuantity(600);
        $platinumTechnite->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(1_709_201)->setStatus(CachedIndustryJob::STATUS_DELIVERED)->setRuns(1));
        $projectService = $this->createMock(IndustryProjectService::class);
        $projectService->method('planOf')->willReturn(new PlannedProduction(self::planOf([self::PLATINUM_TECHNITE => self::intermediateOf(600, 0, self::PLATINUM_TECHNITE_PER_RUN, [self::reactionJobOf(self::PLATINUM_TECHNITE, 2)])], []), []));
        $projectService->expects(self::once())->method('planWithIntermediateStockOf')
            ->with($this->project, $this->project->getOwner(), [self::PLATINUM_TECHNITE => 150])
            ->willReturn(new PlannedProduction(self::planOf([self::PLATINUM_TECHNITE => self::intermediateOf(600, 150, self::PLATINUM_TECHNITE_PER_RUN, [self::reactionJobOf(self::PLATINUM_TECHNITE, 2)])], []), []));

        $nettedLines = $this->stockNettingOf($projectService)->of($this->project, [$platinumTechnite], [self::PLATINUM_TECHNITE => 400], [self::PLATINUM_TECHNITE => 50]);

        self::assertSame([2, 750], [$nettedLines->runsOf($platinumTechnite), $nettedLines->requiredOf($platinumTechnite)]);
    }

    public function testContainerStockEqualToTheOutputOfTheDeliveredRunsNeverAsksTheNetPlan(): void
    {
        $this->crystalliteAlloy->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(1_709_202)->setStatus(CachedIndustryJob::STATUS_DELIVERED)->setRuns(2));
        $projectService = $this->createMock(IndustryProjectService::class);
        $projectService->method('planOf')->willReturn($this->grossPlannedProduction());
        $projectService->expects(self::never())->method('planWithIntermediateStockOf');

        $nettedLines = $this->stockNettingOf($projectService)->of($this->project, [$this->crystalliteAlloy, $this->cobalt], [self::CRYSTALLITE_ALLOY => 400], []);

        self::assertSame([5, 1_000, 500], [$nettedLines->runsOf($this->crystalliteAlloy), $nettedLines->requiredOf($this->crystalliteAlloy), $nettedLines->requiredOf($this->cobalt)]);
    }

    public function testContainerStockEqualToTheApprovedIntermediateContributionNeverAsksTheNetPlan(): void
    {
        $projectService = $this->createMock(IndustryProjectService::class);
        $projectService->method('planOf')->willReturn(new PlannedProduction(self::planOf([self::CRYSTALLITE_ALLOY => self::intermediateOf(1_000, 300, self::CRYSTALLITE_ALLOY_PER_RUN, [self::reactionJobOf(self::CRYSTALLITE_ALLOY, 4)])], [self::COBALT => 400]), []));
        $projectService->expects(self::never())->method('planWithIntermediateStockOf');

        $nettedLines = $this->stockNettingOf($projectService)->of($this->project, [$this->crystalliteAlloy, $this->cobalt], [self::CRYSTALLITE_ALLOY => 300], []);

        self::assertSame([5, 1_000, 500], [$nettedLines->runsOf($this->crystalliteAlloy), $nettedLines->requiredOf($this->crystalliteAlloy), $nettedLines->requiredOf($this->cobalt)]);
    }

    public function testContainerEntryAtZeroNeverAsksAPlan(): void
    {
        $projectService = $this->createMock(IndustryProjectService::class);
        $projectService->expects(self::never())->method('planOf');
        $projectService->expects(self::never())->method('planWithIntermediateStockOf');

        $nettedLines = $this->stockNettingOf($projectService)->of($this->project, [$this->crystalliteAlloy, $this->cobalt], [self::CRYSTALLITE_ALLOY => 0, self::COBALT => 300], []);

        self::assertSame([5, 1_000, 500], [$nettedLines->runsOf($this->crystalliteAlloy), $nettedLines->requiredOf($this->crystalliteAlloy), $nettedLines->requiredOf($this->cobalt)]);
    }

    public function testProjectWithoutContainerNameNeverAsksTheStockNetting(): void
    {
        $stockNetting = $this->createMock(ProjectStockNetting::class);
        $stockNetting->expects(self::never())->method('of');

        $fulfillments = (new ProjectContainerFulfillment(
            $this->containerServiceAnswering(new ProjectContainerStock(ProjectContainerService::REASON_NO_CONTAINER_NAME)),
            $this->readerOfNoStartedJob(),
            new ReadScopeMemory(),
            $stockNetting,
        ))->of($this->project);

        self::assertSame([ContainerStockState::None, 5, 1_000], [$fulfillments->state(), $fulfillments->runsOf($this->crystalliteAlloy), $fulfillments->requiredOf($this->crystalliteAlloy)]);
    }

    public function testNetFiguresAreReadOnOtherInstancesOfTheLinesGivenToTheComputation(): void
    {
        $projectService = $this->createStub(IndustryProjectService::class);
        $projectService->method('planOf')->willReturn($this->grossPlannedProduction());
        $projectService->method('planWithIntermediateStockOf')
            ->willReturn(new PlannedProduction(self::planOf([self::CRYSTALLITE_ALLOY => self::intermediateOf(1_000, 600, self::CRYSTALLITE_ALLOY_PER_RUN, [self::reactionJobOf(self::CRYSTALLITE_ALLOY, 2)])], [self::COBALT => 200, self::CADMIUM => 180]), []));
        $containerService = $this->containerServiceAnswering(new ProjectContainerStock(null, [self::CRYSTALLITE_ALLOY => 600]));

        $fulfillments = (new ProjectContainerFulfillment(
            $containerService,
            $this->readerOfNoStartedJob(),
            new ReadScopeMemory(),
            $this->stockNettingOf($projectService),
        ))->ofWithJobMaterialNeeds($this->project, [$this->crystalliteAlloy, $this->cobalt, $this->cadmium], null);

        self::assertSame(
            [2, 1_000, 200, 180],
            [$fulfillments->runsOf(clone $this->crystalliteAlloy), $fulfillments->requiredOf(clone $this->crystalliteAlloy), $fulfillments->requiredOf(clone $this->cobalt), $fulfillments->requiredOf(clone $this->cadmium)],
        );
    }

    #[Group('issue-2156')]
    public function testFulfillmentsExposeTheNetProductionAndTheContainerQuantitiesForTheWorkStations(): void
    {
        $netted = new PlannedProduction(self::planOf([self::CRYSTALLITE_ALLOY => self::intermediateOf(1_000, 600, self::CRYSTALLITE_ALLOY_PER_RUN, [self::reactionJobOf(self::CRYSTALLITE_ALLOY, 2)])], [self::COBALT => 200, self::CADMIUM => 180]), []);
        $projectService = $this->createMock(IndustryProjectService::class);
        $projectService->method('planOf')->willReturn($this->grossPlannedProduction());
        $projectService->method('planWithIntermediateStockOf')->willReturn($netted);

        $fulfillments = $this->fulfillmentsOf($projectService, [self::CRYSTALLITE_ALLOY => 600, self::COBALT => 50]);

        self::assertSame($netted, $fulfillments->nettedProduction());
        self::assertSame([self::CRYSTALLITE_ALLOY => 600, self::COBALT => 50], $fulfillments->containerQuantitiesByTypeId());
    }

    #[Group('issue-2156')]
    public function testContainerWithoutIntermediateStockHasNoNetProductionButKeepsItsQuantities(): void
    {
        $projectService = $this->createMock(IndustryProjectService::class);

        $fulfillments = $this->fulfillmentsOf($projectService, [self::COBALT => 300]);

        self::assertNull($fulfillments->nettedProduction());
        self::assertSame([self::COBALT => 300], $fulfillments->containerQuantitiesByTypeId());
    }

    #[Group('issue-2156')]
    public function testUnreadableContainerExposesNoQuantityToTheWorkStations(): void
    {
        $fulfillments = (new ProjectContainerFulfillment(
            $this->containerServiceAnswering(new ProjectContainerStock('no_director')),
            $this->readerOfNoStartedJob(),
            new ReadScopeMemory(),
            $this->createMock(ProjectStockNetting::class),
        ))->of($this->project);

        self::assertNull($fulfillments->nettedProduction());
        self::assertSame([], $fulfillments->containerQuantitiesByTypeId());
    }

    private function stockNettingOf(IndustryProjectService $projectService): ProjectStockNetting
    {
        return new ProjectStockNetting($projectService, new ProjectJobMaterialNeedsLoader($projectService, new ReadScopeMemory(), $this->launchedJobNeeds()));
    }

    private function grossPlannedProduction(): PlannedProduction
    {
        return new PlannedProduction(
            self::planOf([self::CRYSTALLITE_ALLOY => self::intermediateOf(1_000, 0, self::CRYSTALLITE_ALLOY_PER_RUN, [self::reactionJobOf(self::CRYSTALLITE_ALLOY, 5)])], [self::COBALT => 500, self::CADMIUM => 450]),
            [],
        );
    }

    private function fulfillmentsOf(IndustryProjectService&MockObject $projectService, array $containerQuantitiesByTypeId): ProjectLineFulfillments
    {
        $memory = new ReadScopeMemory();
        $needsLoader = new ProjectJobMaterialNeedsLoader($projectService, $memory, $this->launchedJobNeeds());
        $bomLineRepository = $this->createStub(IndustryProjectBomLineRepository::class);
        $bomLineRepository->method('findJobLinesWithMatchesByProject')->willReturn([$this->crystalliteAlloy]);

        return (new ProjectContainerFulfillment(
            $this->containerServiceAnswering(new ProjectContainerStock(null, $containerQuantitiesByTypeId)),
            new StartedJobConsumptionReader($bomLineRepository, $this->launchedJobNeeds()),
            $memory,
            new ProjectStockNetting($projectService, $needsLoader),
        ))->of($this->project);
    }

    private function containerServiceAnswering(ProjectContainerStock $stock): ProjectContainerService
    {
        $containerService = $this->createStub(ProjectContainerService::class);
        $containerService->method('containerStockOf')->willReturn($stock);

        return $containerService;
    }

    private function readerOfNoStartedJob(): StartedJobConsumptionReader
    {
        $reader = $this->createStub(StartedJobConsumptionReader::class);
        $reader->method('of')->willReturn(StartedJobConsumption::none());

        return $reader;
    }
}
