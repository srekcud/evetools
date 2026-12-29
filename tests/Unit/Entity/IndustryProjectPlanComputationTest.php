<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\Enum\PlanStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProject::class)]
#[Group('issue-1934')]
final class IndustryProjectPlanComputationTest extends TestCase
{
    private const int THE_FORGE_REGION_ID = 10000002;

    public function testANewProjectHasAReadyPlanWithNoErrorAndNothingPending(): void
    {
        $project = new IndustryProject(new User());

        self::assertSame(PlanStatus::Ready, $project->getPlanStatus());
        self::assertFalse($project->isPlanComputing());
        self::assertNull($project->getPlanError());
        self::assertSame([], $project->getPendingPlanWorkStations());
        self::assertNull($project->getPendingPlanBlacklistTypeIds());
        self::assertSame([], $project->getPendingPlanMarkets());
    }

    public function testRequestingAComputationMergesTheSecondRequestIntoTheFirstOne(): void
    {
        $project = new IndustryProject(new User());

        $returned = $project
            ->requestPlanComputation('a', ['manufacturing' => 'S1'], [34], [self::THE_FORGE_REGION_ID => 'jita'])
            ->requestPlanComputation('b', ['reaction' => 'S2'], null, []);

        self::assertSame($project, $returned);
        self::assertSame(PlanStatus::Computing, $project->getPlanStatus());
        self::assertTrue($project->isPlanComputing());
        self::assertTrue($project->isAwaitingPlanComputation('b'));
        self::assertFalse($project->isAwaitingPlanComputation('a'));
        self::assertSame(['manufacturing' => 'S1', 'reaction' => 'S2'], $project->getPendingPlanWorkStations());
        self::assertSame([34], $project->getPendingPlanBlacklistTypeIds());
        self::assertSame([self::THE_FORGE_REGION_ID => 'jita'], $project->getPendingPlanMarkets());
    }

    public function testFailingKeepsTheErrorAndClearsWhatWasPending(): void
    {
        $project = (new IndustryProject(new User()))->requestPlanComputation('a', ['manufacturing' => 'S1'], [34], []);

        $returned = $project->failPlanComputation('boom');

        self::assertSame($project, $returned);
        self::assertSame(PlanStatus::Failed, $project->getPlanStatus());
        self::assertSame('boom', $project->getPlanError());
        self::assertFalse($project->isAwaitingPlanComputation('a'));
        self::assertSame([], $project->getPendingPlanWorkStations());
        self::assertNull($project->getPendingPlanBlacklistTypeIds());
    }

    public function testMarkingThePlanReadyAfterAComputationClearsTheErrorAndWhatWasPending(): void
    {
        $project = (new IndustryProject(new User()))
            ->requestPlanComputation('a', ['manufacturing' => 'S1'], [34], [self::THE_FORGE_REGION_ID => 'jita'])
            ->failPlanComputation('boom')
            ->requestPlanComputation('b', ['reaction' => 'S2'], [35], []);

        $returned = $project->markPlanReady();

        self::assertSame($project, $returned);
        self::assertSame(PlanStatus::Ready, $project->getPlanStatus());
        self::assertFalse($project->isPlanComputing());
        self::assertNull($project->getPlanError());
        self::assertFalse($project->isAwaitingPlanComputation('b'));
        self::assertSame([], $project->getPendingPlanWorkStations());
        self::assertNull($project->getPendingPlanBlacklistTypeIds());
        self::assertSame([], $project->getPendingPlanMarkets());
    }

    public function testMarkingThePlanReadyAfterAFailureClearsTheError(): void
    {
        $project = (new IndustryProject(new User()))->requestPlanComputation('a', [], null, [])->failPlanComputation('boom');

        $project->markPlanReady();

        self::assertSame(PlanStatus::Ready, $project->getPlanStatus());
        self::assertNull($project->getPlanError());
    }

    public function testRequestingAgainAfterAFailureClearsTheErrorAndStartsFromAnEmptyPending(): void
    {
        $project = (new IndustryProject(new User()))
            ->requestPlanComputation('a', ['manufacturing' => 'S1'], [34], [])
            ->failPlanComputation('boom')
            ->requestPlanComputation('b', ['reaction' => 'S2'], null, []);

        self::assertSame(PlanStatus::Computing, $project->getPlanStatus());
        self::assertNull($project->getPlanError());
        self::assertSame(['reaction' => 'S2'], $project->getPendingPlanWorkStations());
        self::assertNull($project->getPendingPlanBlacklistTypeIds());
    }
}
