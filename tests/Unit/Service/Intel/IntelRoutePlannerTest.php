<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Dto\Intel\RoutePath;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\AnsiblexJumpGateRepository;
use App\Repository\Sde\MapSolarSystemJumpRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Intel\IntelRoutePlanner;
use App\Service\Intel\UserJumpDistances;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(IntelRoutePlanner::class)]
#[Group('issue-1685')]
final class IntelRoutePlannerTest extends TestCase
{
    private const int ORIGIN = 30_168_531;
    private const int FLAGGED_SYSTEM = 30_168_532;
    private const int MIDDLE_SYSTEM = 30_168_533;
    private const int DESTINATION = 30_168_534;
    private const int DETOUR_FIRST = 30_168_535;
    private const int DETOUR_SECOND = 30_168_536;
    private const int DETOUR_THIRD = 30_168_537;
    private const int TIE_GATE_END = 30_168_538;
    private const int USER_ALLIANCE_ID = 99_168_531;
    private const string NOW = '2026-12-24 10:00:00';

    public function testRetainedRouteGoesAroundTheFlaggedSystemWhileTheShortestIgnoresIt(): void
    {
        $plan = $this->planner([])->plan($this->userInAlliance(), self::ORIGIN, self::DESTINATION, false, [self::FLAGGED_SYSTEM]);

        $this->assertEquals(new RoutePath(3, false, [self::ORIGIN, self::FLAGGED_SYSTEM, self::MIDDLE_SYSTEM, self::DESTINATION], []), $plan->shortest);
        $this->assertEquals(new RoutePath(4, false, [self::ORIGIN, self::DETOUR_FIRST, self::DETOUR_SECOND, self::DETOUR_THIRD, self::DESTINATION], []), $plan->retained);
    }

    public function testAnsiblexGateIsUsedWhenBridgesAreRequestedAndSaysWhichSystemItReaches(): void
    {
        $plan = $this->planner($this->gateBetween(self::ORIGIN, self::DESTINATION))
            ->plan($this->userInAlliance(), self::ORIGIN, self::DESTINATION, true, []);

        $expected = new RoutePath(1, true, [self::ORIGIN, self::DESTINATION], [self::DESTINATION]);
        $this->assertEquals($expected, $plan->shortest);
        $this->assertEquals($expected, $plan->retained);
    }

    public function testAnsiblexGateIsIgnoredWhenBridgesAreNotRequested(): void
    {
        $plan = $this->planner($this->gateBetween(self::ORIGIN, self::DESTINATION))
            ->plan($this->userInAlliance(), self::ORIGIN, self::DESTINATION, false, []);

        $this->assertEquals(new RoutePath(3, false, [self::ORIGIN, self::FLAGGED_SYSTEM, self::MIDDLE_SYSTEM, self::DESTINATION], []), $plan->shortest);
    }

    public function testUserWithoutAllianceGetsNoBridgeEvenWhenBridgesAreRequested(): void
    {
        $plan = $this->planner($this->gateBetween(self::ORIGIN, self::DESTINATION))
            ->plan($this->userInAlliance(null), self::ORIGIN, self::DESTINATION, true, []);

        $this->assertEquals(new RoutePath(3, false, [self::ORIGIN, self::FLAGGED_SYSTEM, self::MIDDLE_SYSTEM, self::DESTINATION], []), $plan->shortest);
    }

    public function testStargateRouteIsKeptWhenAGateRouteHasTheSameLength(): void
    {
        $plan = $this->planner($this->gateBetween(self::ORIGIN, self::TIE_GATE_END))
            ->plan($this->userInAlliance(), self::ORIGIN, self::MIDDLE_SYSTEM, true, []);

        $this->assertEquals(new RoutePath(2, false, [self::ORIGIN, self::FLAGGED_SYSTEM, self::MIDDLE_SYSTEM], []), $plan->shortest);
    }

    private function userInAlliance(?int $allianceId = self::USER_ALLIANCE_ID): User
    {
        $character = (new Character())->setAllianceId($allianceId);
        $user = new User();
        $user->addCharacter($character);
        $user->setMainCharacter($character);

        return $user;
    }

    /**
     * @return array<int, list<int>>
     */
    private function gateBetween(int $firstSystemId, int $secondSystemId): array
    {
        return [$firstSystemId => [$secondSystemId], $secondSystemId => [$firstSystemId]];
    }

    /**
     * @param array<int, list<int>> $gateGraph
     */
    private function planner(array $gateGraph): IntelRoutePlanner
    {
        $stargates = $this->createStub(MapSolarSystemJumpRepository::class);
        $stargates->method('getAdjacencyList')->willReturn([
            self::ORIGIN => [self::FLAGGED_SYSTEM, self::DETOUR_FIRST],
            self::FLAGGED_SYSTEM => [self::ORIGIN, self::MIDDLE_SYSTEM],
            self::MIDDLE_SYSTEM => [self::FLAGGED_SYSTEM, self::DESTINATION, self::TIE_GATE_END],
            self::DESTINATION => [self::MIDDLE_SYSTEM, self::DETOUR_THIRD],
            self::DETOUR_FIRST => [self::ORIGIN, self::DETOUR_SECOND],
            self::DETOUR_SECOND => [self::DETOUR_FIRST, self::DETOUR_THIRD],
            self::DETOUR_THIRD => [self::DETOUR_SECOND, self::DESTINATION],
            self::TIE_GATE_END => [self::MIDDLE_SYSTEM],
        ]);
        $gates = $this->createStub(AnsiblexJumpGateRepository::class);
        $gates->method('getAdjacencyList')->willReturn($gateGraph);

        $solarSystems = $this->createStub(MapSolarSystemRepository::class);
        $solarSystems->method('findHighSecuritySolarSystemIds')->willReturn([]);

        return new IntelRoutePlanner(new UserJumpDistances($stargates, $gates, new MockClock(self::NOW)), $solarSystems);
    }
}
