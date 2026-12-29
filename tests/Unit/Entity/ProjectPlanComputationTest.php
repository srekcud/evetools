<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\ProjectPlanComputation;
use App\Enum\PlanStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectPlanComputation::class)]
#[Group('issue-1934')]
final class ProjectPlanComputationTest extends TestCase
{
    private const int THE_FORGE_REGION_ID = 10000002;
    private const int DOMAIN_REGION_ID = 10000043;

    public function testReadyHasNoErrorAndNothingPending(): void
    {
        $computation = ProjectPlanComputation::ready();

        self::assertSame(PlanStatus::Ready, $computation->getStatus());
        self::assertFalse($computation->isComputing());
        self::assertNull($computation->getError());
        self::assertSame([], $computation->getPendingWorkStations());
        self::assertNull($computation->getPendingBlacklistTypeIds());
        self::assertSame([], $computation->getPendingMarkets());
        self::assertFalse($computation->isAwaiting('a'));
    }

    public function testReadyReturnsANewInstanceOnEveryCall(): void
    {
        self::assertNotSame(ProjectPlanComputation::ready(), ProjectPlanComputation::ready());
    }

    public function testRequestingAComputationMovesToComputingAndAwaitsThatRequest(): void
    {
        $computation = ProjectPlanComputation::ready()->requestedWith('a', ['manufacturing' => 'S1'], [34], [self::THE_FORGE_REGION_ID => 'jita']);

        self::assertSame(PlanStatus::Computing, $computation->getStatus());
        self::assertTrue($computation->isComputing());
        self::assertTrue($computation->isAwaiting('a'));
        self::assertSame(['manufacturing' => 'S1'], $computation->getPendingWorkStations());
        self::assertSame([34], $computation->getPendingBlacklistTypeIds());
        self::assertSame([self::THE_FORGE_REGION_ID => 'jita'], $computation->getPendingMarkets());
    }

    public function testASecondRequestMergesTheWorkStationsAndKeepsThePreviousTypeBlacklistWhenItSendsNone(): void
    {
        $computation = ProjectPlanComputation::ready()
            ->requestedWith('a', ['manufacturing' => 'S1'], [34], [])
            ->requestedWith('b', ['reaction' => 'S2'], null, []);

        self::assertSame(PlanStatus::Computing, $computation->getStatus());
        self::assertTrue($computation->isAwaiting('b'));
        self::assertFalse($computation->isAwaiting('a'));
        self::assertSame(['manufacturing' => 'S1', 'reaction' => 'S2'], $computation->getPendingWorkStations());
        self::assertSame([34], $computation->getPendingBlacklistTypeIds());
    }

    public function testASecondRequestReplacesTheStationOfAnActivityAlreadyPending(): void
    {
        $computation = ProjectPlanComputation::ready()
            ->requestedWith('a', ['manufacturing' => 'S1', 'reaction' => 'S2'], null, [])
            ->requestedWith('b', ['manufacturing' => 'S3'], null, []);

        self::assertSame(['manufacturing' => 'S3', 'reaction' => 'S2'], $computation->getPendingWorkStations());
    }

    public function testASecondRequestReplacesThePreviousTypeBlacklistWhenItSendsOne(): void
    {
        $computation = ProjectPlanComputation::ready()
            ->requestedWith('a', [], [34], [])
            ->requestedWith('b', [], [35, 36], []);

        self::assertSame([35, 36], $computation->getPendingBlacklistTypeIds());
    }

    public function testASecondRequestWithAnEmptyTypeBlacklistClearsThePreviousOne(): void
    {
        $computation = ProjectPlanComputation::ready()
            ->requestedWith('a', [], [34], [])
            ->requestedWith('b', [], [], []);

        self::assertSame([], $computation->getPendingBlacklistTypeIds());
    }

    public function testNoTypeBlacklistIsPendingWhenNoRequestEverSentOne(): void
    {
        $computation = ProjectPlanComputation::ready()->requestedWith('a', ['manufacturing' => 'S1'], null, []);

        self::assertTrue($computation->isComputing());
        self::assertSame(['manufacturing' => 'S1'], $computation->getPendingWorkStations());
        self::assertNull($computation->getPendingBlacklistTypeIds());
    }

    public function testASecondRequestMergesTheMarketsKeepingTheirKeys(): void
    {
        $computation = ProjectPlanComputation::ready()
            ->requestedWith('a', [], null, [self::THE_FORGE_REGION_ID => 'jita'])
            ->requestedWith('b', [], null, [self::DOMAIN_REGION_ID => 'amarr']);

        self::assertSame([self::THE_FORGE_REGION_ID => 'jita', self::DOMAIN_REGION_ID => 'amarr'], $computation->getPendingMarkets());
    }

    public function testAProjectIsNotAwaitingARequestThatWasNeverMade(): void
    {
        $computation = ProjectPlanComputation::ready()->requestedWith('a', [], null, []);

        self::assertTrue($computation->isAwaiting('a'));
        self::assertFalse($computation->isAwaiting('z'));
    }

    public function testFailingKeepsTheErrorAndClearsWhatWasPending(): void
    {
        $computation = ProjectPlanComputation::ready()
            ->requestedWith('a', ['manufacturing' => 'S1'], [34], [self::THE_FORGE_REGION_ID => 'jita'])
            ->failed('boom');

        self::assertSame(PlanStatus::Failed, $computation->getStatus());
        self::assertFalse($computation->isComputing());
        self::assertSame('boom', $computation->getError());
        self::assertFalse($computation->isAwaiting('a'));
        self::assertSame([], $computation->getPendingWorkStations());
        self::assertNull($computation->getPendingBlacklistTypeIds());
        self::assertSame([], $computation->getPendingMarkets());
    }

    public function testFailingWithoutAMessageKeepsANullError(): void
    {
        $computation = ProjectPlanComputation::ready()->requestedWith('a', [], null, [])->failed(null);

        self::assertSame(PlanStatus::Failed, $computation->getStatus());
        self::assertNull($computation->getError());
    }

    public function testRequestingAgainAfterAFailureClearsTheErrorAndStartsFromAnEmptyPending(): void
    {
        $computation = ProjectPlanComputation::ready()
            ->requestedWith('a', ['manufacturing' => 'S1'], [34], [])
            ->failed('boom')
            ->requestedWith('b', ['reaction' => 'S2'], null, []);

        self::assertSame(PlanStatus::Computing, $computation->getStatus());
        self::assertNull($computation->getError());
        self::assertSame(['reaction' => 'S2'], $computation->getPendingWorkStations());
        self::assertNull($computation->getPendingBlacklistTypeIds());
    }

    public function testEveryTransitionReturnsANewInstanceAndLeavesTheOriginalUntouched(): void
    {
        $ready = ProjectPlanComputation::ready();
        $computing = $ready->requestedWith('a', ['manufacturing' => 'S1'], [34], []);
        $failed = $computing->failed('boom');

        self::assertNotSame($ready, $computing);
        self::assertNotSame($computing, $failed);
        self::assertSame(PlanStatus::Ready, $ready->getStatus());
        self::assertSame([], $ready->getPendingWorkStations());
        self::assertSame(PlanStatus::Computing, $computing->getStatus());
        self::assertTrue($computing->isAwaiting('a'));
        self::assertNull($computing->getError());
    }
}
