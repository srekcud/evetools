<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Industry\Domain\Job;
use App\Industry\Domain\Plan;
use App\Repository\IndustryProjectBomLineRepository;
use App\Service\Industry\Project\ContainerStockState;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectContainerService;
use App\Service\Industry\Project\ProjectContainerStock;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\ProjectStockNetting;
use App\Service\Industry\Project\StartedJobConsumptionReader;
use App\Service\Industry\Project\StockNettedLines;
use App\Service\Memory\ReadScopeMemory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectStockNetting::class)]
#[CoversClass(StockNettedLines::class)]
#[CoversClass(ProjectLineFulfillments::class)]
#[CoversClass(IndustryProjectService::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1709')]
final class ContainerIntermediateStockNettingTest extends TestCase
{
    use BuildsLaunchedJobNeeds;
    use BuildsProjectServiceOnGoldenSde;

    private const int SCANDIUM = 16639;
    private const int VANADIUM = 16642;
    private const int PROJECT_MATERIAL_EFFICIENCY = 10;
    private const int PROJECT_TIME_EFFICIENCY = 20;
    private const int FERNITE_ALLOY_DELIVERED_JOB_ID = 1_709_001;
    private const int FERNITE_ALLOY_ACTIVE_JOB_ID = 1_709_002;

    private const array HYDROGEN_FUEL_BLOCK_TWO_RUNS_LEAVES = [
        44 => 8, 3683 => 40, 3689 => 8, 9832 => 17, 9848 => 2, 16272 => 306, 16273 => 630, 16275 => 36, 17889 => 810,
    ];

    private IndustryProject $project;

    protected function setUp(): void
    {
        $this->setUpGoldenSde();
        $this->project = $this->soloProjectOf([[self::FERNITE_CARBIDE, 10, self::PROJECT_MATERIAL_EFFICIENCY, self::PROJECT_TIME_EFFICIENCY]]);
        $this->projectService->buildBom($this->project, $this->owner);
    }

    public function testEmptyContainerKeepsThePersistedRunsAndRequiredQuantities(): void
    {
        $fulfillments = $this->fulfillmentsWithContainer([]);

        self::assertSame([5, 1_000, 0], $this->runsRequiredAndFulfilledOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame(500, $fulfillments->requiredOf($this->materialLineOf($this->project, self::SCANDIUM)));
        self::assertSame([3, 120, 0], $this->runsRequiredAndFulfilledOf($fulfillments, $this->hydrogenFuelBlock()));
    }

    public function testIntermediateFullyCoveredByTheContainerHasNoRunLeftAndReleasesItsInputsOnTwoLevels(): void
    {
        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 1_000]);

        self::assertSame([0, 1_000, 1_000, 0], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame(
            [0, 0],
            [$fulfillments->requiredOf($this->materialLineOf($this->project, self::SCANDIUM)), $fulfillments->requiredOf($this->materialLineOf($this->project, self::VANADIUM))],
        );
        self::assertSame([2, 80], $this->runsAndRequiredOf($fulfillments, $this->hydrogenFuelBlock()));
        self::assertSame(self::HYDROGEN_FUEL_BLOCK_TWO_RUNS_LEAVES, $this->requiredOfHydrogenFuelBlockLeaves($fulfillments));
        self::assertSame([5, 1_000], $this->runsAndRequiredOf($fulfillments, $this->lineOf($this->project, self::CERAMIC_POWDER, 'reaction', 'component')));
        self::assertSame(5, $this->ferniteAlloy()->getRuns());
    }

    public function testIntermediatePartlyCoveredByTheContainerPlansTheRunsLeftAndKeepsItsStockInItsRequiredQuantity(): void
    {
        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 300]);

        self::assertSame([4, 1_100, 300, 800], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame(400, $fulfillments->requiredOf($this->materialLineOf($this->project, self::SCANDIUM)));
        self::assertSame([3, 120], $this->runsAndRequiredOf($fulfillments, $this->hydrogenFuelBlock()));
        self::assertSame([5, 1_000], [$this->ferniteAlloy()->getRuns(), $this->ferniteAlloy()->getRequiredQuantity()]);
    }

    public function testContainerStockAboveTheDemandOfAnIntermediateFulfilsItsLineUpToItsRequiredQuantityOnly(): void
    {
        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 1_500]);

        self::assertSame([0, 1_000, 1_000, 0], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame(0, $fulfillments->requiredOf($this->materialLineOf($this->project, self::SCANDIUM)));
        self::assertSame([2, 80], $this->runsAndRequiredOf($fulfillments, $this->hydrogenFuelBlock()));
    }

    public function testContainerStockOfAnIntermediateBelowOneRunReducesItsRunsLikeAnApprovedIntermediateContribution(): void
    {
        $fulfillments = $this->fulfillmentsWithContainer([self::HYDROGEN_FUEL_BLOCK => 30]);

        self::assertSame([2, 110, 30, 80], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->hydrogenFuelBlock()));
        self::assertSame([5, 1_000], $this->runsAndRequiredOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame(500, $fulfillments->requiredOf($this->materialLineOf($this->project, self::SCANDIUM)));
    }

    public function testContainerStockOfAnIntermediateAboveOneRunRoundsTheRunsLeftUp(): void
    {
        $fulfillments = $this->fulfillmentsWithContainer([self::HYDROGEN_FUEL_BLOCK => 61]);

        self::assertSame([1, 101, 61, 40], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->hydrogenFuelBlock()));
        self::assertSame([5, 1_000], $this->runsAndRequiredOf($fulfillments, $this->ferniteAlloy()));
    }

    public function testCoveredIntermediateAndContainerStockOfItsInputAddUpOverTheThreeConsumersOfTheInput(): void
    {
        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 1_000, self::HYDROGEN_FUEL_BLOCK => 40]);

        self::assertSame([0, 1_000], $this->runsAndRequiredOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame(0, $fulfillments->requiredOf($this->materialLineOf($this->project, self::SCANDIUM)));
        self::assertSame([1, 80, 40, 40], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->hydrogenFuelBlock()));
    }

    public function testOutputOfTheDeliveredJobsOfTheProjectIsNotExternalStock(): void
    {
        $this->ferniteAlloy()->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(self::FERNITE_ALLOY_DELIVERED_JOB_ID)->setStatus(CachedIndustryJob::STATUS_DELIVERED)->setRuns(2));

        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 400]);

        self::assertSame([5, 1_000, 400, 600], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame([500, 200], $this->requiredAndFulfilledOf($fulfillments, $this->materialLineOf($this->project, self::SCANDIUM)));
    }

    public function testInputConsumedByTheDeliveredJobsCountsAsExternalStockOfThatInput(): void
    {
        $this->ferniteAlloy()->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(self::FERNITE_ALLOY_DELIVERED_JOB_ID)->setStatus(CachedIndustryJob::STATUS_DELIVERED)->setRuns(2));

        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 400]);

        self::assertSame([3, 130, 10, 120], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->hydrogenFuelBlock()));
    }

    public function testContainerStockOfAnIntermediateWithActiveJobsKeepsTheLaunchedRunsAndCountsTheConsumedInputsAsFulfilled(): void
    {
        $this->ferniteAlloy()->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(self::FERNITE_ALLOY_ACTIVE_JOB_ID)->setStatus(CachedIndustryJob::STATUS_ACTIVE)->setRuns(2));

        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 600]);

        self::assertSame([2, 1_000, 600, 400], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame([200, 200], $this->requiredAndFulfilledOf($fulfillments, $this->materialLineOf($this->project, self::SCANDIUM)));
        self::assertSame([200, 200], $this->requiredAndFulfilledOf($fulfillments, $this->materialLineOf($this->project, self::VANADIUM)));
    }

    public function testInputConsumedByTheActiveJobsOfAReducedIntermediateCountsAsExternalStockOfThatInput(): void
    {
        $this->ferniteAlloy()->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(self::FERNITE_ALLOY_ACTIVE_JOB_ID)->setStatus(CachedIndustryJob::STATUS_ACTIVE)->setRuns(2));

        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 600]);

        self::assertSame([2, 90, 10, 80], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->hydrogenFuelBlock()));
    }

    public function testContainerStockEqualToTheApprovedIntermediateContributionIsNotCountedTwice(): void
    {
        $this->approvedMaterialContribution($this->project, $this->ferniteAlloy(), 300);
        $this->projectService->buildBom($this->project, $this->owner);

        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 300]);

        self::assertSame([4, 1_100, 300], $this->runsRequiredAndFulfilledOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame(400, $fulfillments->requiredOf($this->materialLineOf($this->project, self::SCANDIUM)));
        self::assertSame([3, 120], $this->runsAndRequiredOf($fulfillments, $this->hydrogenFuelBlock()));
    }

    public function testUnreadableContainerKeepsThePersistedRunsAndRequiredQuantities(): void
    {
        $fulfillments = $this->fulfillmentsOf(new ProjectContainerStock('no_director'));

        self::assertSame(ContainerStockState::Unknown, $fulfillments->state());
        self::assertSame([5, 1_000], $this->runsAndRequiredOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame(500, $fulfillments->requiredOf($this->materialLineOf($this->project, self::SCANDIUM)));
        self::assertSame([3, 120], $this->runsAndRequiredOf($fulfillments, $this->hydrogenFuelBlock()));
    }

    public function testRunsAlreadyLaunchedAreAFloorAndTheInputsOfTheNetPlanCapTheirFulfilledQuantity(): void
    {
        $this->ferniteAlloy()->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(self::FERNITE_ALLOY_ACTIVE_JOB_ID)->setStatus(CachedIndustryJob::STATUS_ACTIVE)->setRuns(5));

        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 1_000]);

        self::assertSame(5, $fulfillments->runsOf($this->ferniteAlloy()));
        self::assertSame([0, 0], $this->requiredAndFulfilledOf($fulfillments, $this->materialLineOf($this->project, self::SCANDIUM)));
    }

    public function testCopyLineOfAReducedIntermediateKeepsItsRunsAndRequiredQuantity(): void
    {
        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 1_000]);

        self::assertSame([3, 3], $this->runsAndRequiredOf($fulfillments, $this->lineOf($this->project, self::HYDROGEN_FUEL_BLOCK, 'copy', 'blueprint')));
        self::assertSame([10, 100_000], $this->runsAndRequiredOf($fulfillments, $this->lineOf($this->project, self::FERNITE_CARBIDE, 'reaction', 'final')));
    }

    public function testNetPlanTakesTheLargestOfTheApprovedIntermediateContributionAndTheGivenStockNeverTheirSum(): void
    {
        $this->approvedMaterialContribution($this->project, $this->ferniteAlloy(), 300);

        $plannedProduction = $this->projectService->planWithIntermediateStockOf($this->project, $this->owner, [self::FERNITE_ALLOY => 500]);

        self::assertSame(
            [3],
            array_map(static fn ($job): int => $job->runs->value, $plannedProduction->plan->jobsFor(self::FERNITE_ALLOY)),
        );
        self::assertSame(300, $plannedProduction->plan->leaves[self::SCANDIUM]->value);
    }

    public function testContainerStockOfAnIntermediateBelowItsDemandByLessThanOneRunKeepsItsRunsAndAddsTheStockToItsRequiredQuantity(): void
    {
        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 100]);

        self::assertSame([5, 1_100, 100, 1_000], $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->ferniteAlloy()));
        self::assertSame(500, $fulfillments->requiredOf($this->materialLineOf($this->project, self::SCANDIUM)));
        self::assertSame([3, 120], $this->runsAndRequiredOf($fulfillments, $this->hydrogenFuelBlock()));
    }

    public function testLaunchedRunsKeepTheirRunsAndTheExternalStockStaysInTheRequiredQuantity(): void
    {
        $this->ferniteAlloy()->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(self::FERNITE_ALLOY_ACTIVE_JOB_ID)->setStatus(CachedIndustryJob::STATUS_ACTIVE)->setRuns(5));

        $fulfillments = $this->fulfillmentsWithContainer([self::FERNITE_ALLOY => 1_000]);

        self::assertSame(
            [5, 2_000, 1_000, 1_000],
            $this->runsRequiredFulfilledAndRemainingOf($fulfillments, $this->ferniteAlloy()),
        );
    }

    public function testStockOfATypeThatIsAlsoAFinalTargetIsNotReadByTheNetPlan(): void
    {
        $project = $this->soloProjectOf([
            [self::FERNITE_CARBIDE, 10, self::PROJECT_MATERIAL_EFFICIENCY, self::PROJECT_TIME_EFFICIENCY],
            [self::FERNITE_ALLOY, 3, self::PROJECT_MATERIAL_EFFICIENCY, self::PROJECT_TIME_EFFICIENCY],
        ]);

        $grossPlan = $this->projectService->planOf($project, $this->owner)->plan;
        $nettedPlan = $this->projectService->planWithIntermediateStockOf($project, $this->owner, [self::FERNITE_ALLOY => 1_000])->plan;

        self::assertSame([8, 3, 800], [self::runsOfJobsFor($grossPlan, self::FERNITE_ALLOY), self::runsOfJobsFor($grossPlan, self::HYDROGEN_FUEL_BLOCK), $grossPlan->leaves[self::SCANDIUM]->value]);
        self::assertSame([8, 3, 800], [self::runsOfJobsFor($nettedPlan, self::FERNITE_ALLOY), self::runsOfJobsFor($nettedPlan, self::HYDROGEN_FUEL_BLOCK), $nettedPlan->leaves[self::SCANDIUM]->value]);
    }

    public function testNetPlanReducesTheRunsOfAnIntermediateByItsApprovedContributionOnTopOfTheExternalStockOfAnother(): void
    {
        $this->approvedMaterialContribution($this->project, $this->hydrogenFuelBlock(), 40);

        $nettedPlan = $this->projectService->planWithIntermediateStockOf($this->project, $this->owner, [self::FERNITE_ALLOY => 1_000])->plan;

        self::assertSame([0, 1], [self::runsOfJobsFor($nettedPlan, self::FERNITE_ALLOY), self::runsOfJobsFor($nettedPlan, self::HYDROGEN_FUEL_BLOCK)]);
    }

    public function testNetPlanWithoutExternalStockIsTheGrossPlanOfTheSameTargetsAndBlacklist(): void
    {
        $project = $this->soloProjectOf([
            [self::FERNITE_CARBIDE, 10, self::PROJECT_MATERIAL_EFFICIENCY, self::PROJECT_TIME_EFFICIENCY],
            [self::FERNITE_ALLOY, 3, self::PROJECT_MATERIAL_EFFICIENCY, self::PROJECT_TIME_EFFICIENCY],
        ]);
        $project->changeProductionSettings($project->getProductionSettings()->withBlacklistTypeIds([self::CERAMIC_POWDER]));

        $grossPlan = $this->projectService->planOf($project, $this->owner)->plan;
        $nettedPlan = $this->projectService->planWithIntermediateStockOf($project, $this->owner, [])->plan;

        self::assertEquals($grossPlan, $nettedPlan);
        self::assertSame([true, false], [isset($nettedPlan->leaves[self::CERAMIC_POWDER]), isset($nettedPlan->intermediates[self::CERAMIC_POWDER])]);
        self::assertSame([8, 3], [self::runsOfJobsFor($nettedPlan, self::FERNITE_ALLOY), self::runsOfJobsFor($nettedPlan, self::HYDROGEN_FUEL_BLOCK)]);
    }

    private function fulfillmentsWithContainer(array $containerQuantitiesByTypeId): ProjectLineFulfillments
    {
        return $this->fulfillmentsOf(new ProjectContainerStock(null, $containerQuantitiesByTypeId));
    }

    private function fulfillmentsOf(ProjectContainerStock $stock): ProjectLineFulfillments
    {
        $containerService = $this->createStub(ProjectContainerService::class);
        $containerService->method('containerStockOf')->willReturn($stock);
        $bomLineRepository = $this->createStub(IndustryProjectBomLineRepository::class);
        $bomLineRepository->method('findJobLinesWithMatchesByProject')->willReturnCallback(fn (): array => $this->jobLinesOf($this->project));
        $memory = new ReadScopeMemory();
        $needsLoader = new ProjectJobMaterialNeedsLoader($this->projectService, $memory, $this->launchedJobNeeds($this->blueprintCatalog));

        return (new ProjectContainerFulfillment(
            $containerService,
            new StartedJobConsumptionReader($bomLineRepository, $this->launchedJobNeeds($this->blueprintCatalog)),
            $memory,
            new ProjectStockNetting($this->projectService, $needsLoader),
        ))->of($this->project);
    }

    private function ferniteAlloy(): IndustryProjectBomLine
    {
        return $this->lineOf($this->project, self::FERNITE_ALLOY, 'reaction', 'component');
    }

    private function hydrogenFuelBlock(): IndustryProjectBomLine
    {
        return $this->lineOf($this->project, self::HYDROGEN_FUEL_BLOCK, 'manufacturing', 'component');
    }

    private function requiredOfHydrogenFuelBlockLeaves(ProjectLineFulfillments $fulfillments): array
    {
        $requiredByTypeId = [];
        foreach (array_keys(self::HYDROGEN_FUEL_BLOCK_TWO_RUNS_LEAVES) as $typeId) {
            $requiredByTypeId[$typeId] = $fulfillments->requiredOf($this->materialLineOf($this->project, $typeId));
        }

        return $requiredByTypeId;
    }

    private function runsAndRequiredOf(ProjectLineFulfillments $fulfillments, IndustryProjectBomLine $line): array
    {
        return [$fulfillments->runsOf($line), $fulfillments->requiredOf($line)];
    }

    private function requiredAndFulfilledOf(ProjectLineFulfillments $fulfillments, IndustryProjectBomLine $line): array
    {
        return [$fulfillments->requiredOf($line), $fulfillments->fulfilledOf($line)];
    }

    private function runsRequiredAndFulfilledOf(ProjectLineFulfillments $fulfillments, IndustryProjectBomLine $line): array
    {
        return [$fulfillments->runsOf($line), $fulfillments->requiredOf($line), $fulfillments->fulfilledOf($line)];
    }

    private function runsRequiredFulfilledAndRemainingOf(ProjectLineFulfillments $fulfillments, IndustryProjectBomLine $line): array
    {
        return [$fulfillments->runsOf($line), $fulfillments->requiredOf($line), $fulfillments->fulfilledOf($line), $fulfillments->remainingOf($line)];
    }

    private static function runsOfJobsFor(Plan $plan, int $productTypeId): int
    {
        return array_sum(array_map(static fn (Job $job): int => $job->runs->value, $plan->jobsFor($productTypeId)));
    }
}
