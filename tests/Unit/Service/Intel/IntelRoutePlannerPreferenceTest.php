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
use App\Service\Intel\RoutePreference;
use App\Service\Intel\UserJumpDistances;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(IntelRoutePlanner::class)]
#[CoversClass(RoutePreference::class)]
#[Group('issue-2209')]
final class IntelRoutePlannerPreferenceTest extends TestCase
{
    private const int ORIGIN = 30_220_901;
    private const int LOW_SEC_SHORTCUT = 30_220_902;
    private const int SAFE_DETOUR_FIRST = 30_220_903;
    private const int SAFE_DETOUR_SECOND = 30_220_904;
    private const int DESTINATION = 30_220_905;
    private const int HIGH_SEC_SHORTCUT = 30_220_906;
    private const int LOW_SEC_DETOUR_FIRST = 30_220_907;
    private const int LOW_SEC_DETOUR_SECOND = 30_220_908;
    private const int HIGH_SEC_HUNT_DESTINATION = 30_220_909;
    private const int ONLY_LOW_SEC_ORIGIN = 30_220_910;
    private const int ONLY_LOW_SEC_MIDDLE = 30_220_911;
    private const int ONLY_LOW_SEC_DESTINATION = 30_220_912;
    private const int TIE_ORIGIN = 30_220_913;
    private const int TIE_MIDDLE = 30_220_914;
    private const int TIE_SIDE = 30_220_915;
    private const int TIE_DESTINATION = 30_220_916;
    private const int TIE_FIRST = 30_220_918;
    private const int TIE_MIDDLE_SECOND = 30_220_919;
    private const int GATE_ONLY_ISLAND = 30_220_917;
    private const int USER_ALLIANCE_ID = 99_220_901;
    private const string NOW = '2027-01-01 10:00:00';

    public function testSaferRouteGoesAroundTheLowSecSystemWhileTheShortestCrossesIt(): void
    {
        $plan = $this->planner()->plan($this->user(), self::ORIGIN, self::DESTINATION, false, [], RoutePreference::Safer);

        $this->assertEquals(new RoutePath(2, false, [self::ORIGIN, self::LOW_SEC_SHORTCUT, self::DESTINATION], []), $plan->shortest);
        $this->assertEquals(new RoutePath(3, false, [self::ORIGIN, self::SAFE_DETOUR_FIRST, self::SAFE_DETOUR_SECOND, self::DESTINATION], []), $plan->retained);
    }

    public function testShortestPreferenceKeepsTheLowSecShortcut(): void
    {
        $plan = $this->planner()->plan($this->user(), self::ORIGIN, self::DESTINATION, false, [], RoutePreference::Shortest);

        $this->assertEquals(new RoutePath(2, false, [self::ORIGIN, self::LOW_SEC_SHORTCUT, self::DESTINATION], []), $plan->retained);
    }

    public function testShortestPreferenceKeepsTheHighSecShortcut(): void
    {
        $plan = $this->planner()->plan($this->user(), self::ORIGIN, self::HIGH_SEC_HUNT_DESTINATION, false, [], RoutePreference::Shortest);

        $this->assertEquals(new RoutePath(2, false, [self::ORIGIN, self::HIGH_SEC_SHORTCUT, self::HIGH_SEC_HUNT_DESTINATION], []), $plan->retained);
    }

    public function testStargateRouteIsKeptWhenABridgeRouteHasTheSameSecurityCost(): void
    {
        $plan = $this->planner($this->gateBetween(self::TIE_FIRST, self::TIE_SIDE))
            ->plan($this->user(), self::TIE_ORIGIN, self::TIE_DESTINATION, true, [], RoutePreference::Safer);

        $this->assertEquals(new RoutePath(3, false, [self::TIE_ORIGIN, self::TIE_MIDDLE, self::TIE_MIDDLE_SECOND, self::TIE_DESTINATION], []), $plan->retained);
    }

    public function testSaferRouteReachesASystemOnlyAnAnsiblexGateLeadsTo(): void
    {
        $plan = $this->planner($this->gateBetween(self::ORIGIN, self::GATE_ONLY_ISLAND))
            ->plan($this->user(), self::ORIGIN, self::GATE_ONLY_ISLAND, true, [], RoutePreference::Safer);

        $this->assertEquals(new RoutePath(1, true, [self::ORIGIN, self::GATE_ONLY_ISLAND], [self::GATE_ONLY_ISLAND]), $plan->retained);
    }

    public function testAvoidHighSecRouteGoesThroughLowSecWhileTheShortestCrossesHighSec(): void
    {
        $plan = $this->planner()->plan($this->user(), self::ORIGIN, self::HIGH_SEC_HUNT_DESTINATION, false, [], RoutePreference::AvoidHighSec);

        $this->assertEquals(new RoutePath(2, false, [self::ORIGIN, self::HIGH_SEC_SHORTCUT, self::HIGH_SEC_HUNT_DESTINATION], []), $plan->shortest);
        $this->assertEquals(new RoutePath(3, false, [self::ORIGIN, self::LOW_SEC_DETOUR_FIRST, self::LOW_SEC_DETOUR_SECOND, self::HIGH_SEC_HUNT_DESTINATION], []), $plan->retained);
    }

    public function testSaferRouteStillCrossesLowSecWhenNoOtherPathExists(): void
    {
        $plan = $this->planner()->plan($this->user(), self::ONLY_LOW_SEC_ORIGIN, self::ONLY_LOW_SEC_DESTINATION, false, [], RoutePreference::Safer);

        $this->assertEquals(new RoutePath(2, false, [self::ONLY_LOW_SEC_ORIGIN, self::ONLY_LOW_SEC_MIDDLE, self::ONLY_LOW_SEC_DESTINATION], []), $plan->retained);
    }

    public function testSaferRouteStillHonoursTheAvoidedSystems(): void
    {
        $plan = $this->planner()->plan($this->user(), self::ORIGIN, self::DESTINATION, false, [self::SAFE_DETOUR_FIRST], RoutePreference::Safer);

        $this->assertEquals(new RoutePath(2, false, [self::ORIGIN, self::LOW_SEC_SHORTCUT, self::DESTINATION], []), $plan->retained);
    }

    public function testSaferRouteUsesABridgeThatLeadsStraightToHighSec(): void
    {
        $plan = $this->planner($this->gateBetween(self::ORIGIN, self::DESTINATION))
            ->plan($this->user(), self::ORIGIN, self::DESTINATION, true, [], RoutePreference::Safer);

        $this->assertEquals(new RoutePath(1, true, [self::ORIGIN, self::DESTINATION], [self::DESTINATION]), $plan->retained);
    }

    public function testSaferRouteIgnoresABridgeThatLandsInLowSec(): void
    {
        $plan = $this->planner($this->gateBetween(self::ORIGIN, self::LOW_SEC_SHORTCUT))
            ->plan($this->user(), self::ORIGIN, self::DESTINATION, true, [], RoutePreference::Safer);

        $this->assertEquals(new RoutePath(3, false, [self::ORIGIN, self::SAFE_DETOUR_FIRST, self::SAFE_DETOUR_SECOND, self::DESTINATION], []), $plan->retained);
    }

    public function testPreferenceValuesAreTheOnesOfTheQueryParameter(): void
    {
        $this->assertSame(['shortest', 'safer', 'avoidHighSec'], array_map(static fn (RoutePreference $preference): string => $preference->value, RoutePreference::cases()));
    }

    private function user(): User
    {
        $character = (new Character())->setAllianceId(self::USER_ALLIANCE_ID);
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
    private function planner(array $gateGraph = []): IntelRoutePlanner
    {
        $stargates = $this->createStub(MapSolarSystemJumpRepository::class);
        $stargates->method('getAdjacencyList')->willReturn([
            self::ORIGIN => [self::LOW_SEC_SHORTCUT, self::SAFE_DETOUR_FIRST, self::HIGH_SEC_SHORTCUT, self::LOW_SEC_DETOUR_FIRST],
            self::LOW_SEC_SHORTCUT => [self::ORIGIN, self::DESTINATION],
            self::SAFE_DETOUR_FIRST => [self::ORIGIN, self::SAFE_DETOUR_SECOND],
            self::SAFE_DETOUR_SECOND => [self::SAFE_DETOUR_FIRST, self::DESTINATION],
            self::DESTINATION => [self::LOW_SEC_SHORTCUT, self::SAFE_DETOUR_SECOND],
            self::HIGH_SEC_SHORTCUT => [self::ORIGIN, self::HIGH_SEC_HUNT_DESTINATION],
            self::LOW_SEC_DETOUR_FIRST => [self::ORIGIN, self::LOW_SEC_DETOUR_SECOND],
            self::LOW_SEC_DETOUR_SECOND => [self::LOW_SEC_DETOUR_FIRST, self::HIGH_SEC_HUNT_DESTINATION],
            self::HIGH_SEC_HUNT_DESTINATION => [self::HIGH_SEC_SHORTCUT, self::LOW_SEC_DETOUR_SECOND],
            self::ONLY_LOW_SEC_ORIGIN => [self::ONLY_LOW_SEC_MIDDLE],
            self::ONLY_LOW_SEC_MIDDLE => [self::ONLY_LOW_SEC_ORIGIN, self::ONLY_LOW_SEC_DESTINATION],
            self::ONLY_LOW_SEC_DESTINATION => [self::ONLY_LOW_SEC_MIDDLE],
            self::TIE_ORIGIN => [self::TIE_FIRST, self::TIE_MIDDLE],
            self::TIE_FIRST => [self::TIE_ORIGIN],
            self::TIE_MIDDLE => [self::TIE_ORIGIN, self::TIE_MIDDLE_SECOND],
            self::TIE_MIDDLE_SECOND => [self::TIE_MIDDLE, self::TIE_DESTINATION],
            self::TIE_SIDE => [self::TIE_DESTINATION],
            self::TIE_DESTINATION => [self::TIE_MIDDLE_SECOND, self::TIE_SIDE],
        ]);
        $gates = $this->createStub(AnsiblexJumpGateRepository::class);
        $gates->method('getAdjacencyList')->willReturn($gateGraph);
        $solarSystems = $this->createStub(MapSolarSystemRepository::class);
        $solarSystems->method('findHighSecuritySolarSystemIds')->willReturn([
            self::ORIGIN,
            self::SAFE_DETOUR_FIRST,
            self::SAFE_DETOUR_SECOND,
            self::DESTINATION,
            self::HIGH_SEC_SHORTCUT,
            self::HIGH_SEC_HUNT_DESTINATION,
            self::ONLY_LOW_SEC_ORIGIN,
            self::ONLY_LOW_SEC_DESTINATION,
            self::TIE_ORIGIN,
            self::TIE_FIRST,
            self::TIE_MIDDLE,
            self::TIE_MIDDLE_SECOND,
            self::TIE_SIDE,
            self::TIE_DESTINATION,
            self::GATE_ONLY_ISLAND,
        ]);

        return new IntelRoutePlanner(new UserJumpDistances($stargates, $gates, new MockClock(self::NOW)), $solarSystems);
    }
}
