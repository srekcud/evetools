<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Dto\Intel\JumpRoute;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\AnsiblexJumpGateRepository;
use App\Repository\Sde\MapSolarSystemJumpRepository;
use App\Service\Intel\UserJumpDistances;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(UserJumpDistances::class)]
final class UserJumpDistancesTest extends TestCase
{
    private const int SYSTEM_A = 30000001;
    private const int SYSTEM_B = 30000002;
    private const int SYSTEM_C = 30000003;
    private const int SYSTEM_D = 30000004;
    private const int SYSTEM_BEYOND_STARGATES = 30000005;
    private const int UNKNOWN_SYSTEM = 30009999;
    private const int USER_ALLIANCE_ID = 99001667;
    private const string NOW = '2026-12-24 10:00:00';
    private const string GATE_FRESHNESS_LIMIT = '2026-12-17 10:00:00';

    public function testAnsiblexGateBetweenTheEndsOfAStargateChainMakesItOneJumpAndSaysTheRouteUsesAGate(): void
    {
        $route = $this->distances([self::SYSTEM_A => [self::SYSTEM_D], self::SYSTEM_D => [self::SYSTEM_A]])
            ->routeBetween($this->userInAlliance(), self::SYSTEM_A, self::SYSTEM_D);

        $this->assertEquals(new JumpRoute(1, true), $route);
    }

    public function testTheGateIsBidirectional(): void
    {
        $route = $this->distances([self::SYSTEM_A => [self::SYSTEM_D], self::SYSTEM_D => [self::SYSTEM_A]])
            ->routeBetween($this->userInAlliance(), self::SYSTEM_D, self::SYSTEM_A);

        $this->assertEquals(new JumpRoute(1, true), $route);
    }

    public function testGateOnlyShortensTheRoutesThatPassThroughIt(): void
    {
        $distances = $this->distances([self::SYSTEM_B => [self::SYSTEM_D], self::SYSTEM_D => [self::SYSTEM_B]]);

        $this->assertEquals(new JumpRoute(1, false), $distances->routeBetween($this->userInAlliance(), self::SYSTEM_A, self::SYSTEM_B));
        $this->assertEquals(new JumpRoute(2, true), $distances->routeBetween($this->userInAlliance(), self::SYSTEM_A, self::SYSTEM_D));
    }

    public function testTieBetweenAStargateAndAGateIsReportedAsStargateRoute(): void
    {
        $route = $this->distances([self::SYSTEM_A => [self::SYSTEM_B], self::SYSTEM_B => [self::SYSTEM_A]])
            ->routeBetween($this->userInAlliance(), self::SYSTEM_A, self::SYSTEM_B);

        $this->assertEquals(new JumpRoute(1, false), $route);
    }

    public function testGateReachesASystemNoStargatePathReaches(): void
    {
        $route = $this->distances([self::SYSTEM_D => [self::SYSTEM_BEYOND_STARGATES], self::SYSTEM_BEYOND_STARGATES => [self::SYSTEM_D]])
            ->routeBetween($this->userInAlliance(), self::SYSTEM_A, self::SYSTEM_BEYOND_STARGATES);

        $this->assertEquals(new JumpRoute(4, true), $route);
    }

    public function testSystemReachedByNeitherStargatesNorGatesIsUnknown(): void
    {
        $route = $this->distances([])->routeBetween($this->userInAlliance(), self::SYSTEM_A, self::SYSTEM_BEYOND_STARGATES);

        $this->assertNull($route);
    }

    public function testSystemAbsentFromBothGraphsIsUnknown(): void
    {
        $route = $this->distances([])->routeBetween($this->userInAlliance(), self::UNKNOWN_SYSTEM, self::SYSTEM_A);

        $this->assertNull($route);
    }

    public function testSameSystemIsZeroJumpsWithoutGate(): void
    {
        $route = $this->distances([])->routeBetween($this->userInAlliance(), self::UNKNOWN_SYSTEM, self::UNKNOWN_SYSTEM);

        $this->assertEquals(new JumpRoute(0, false), $route);
    }

    public function testUserWithoutAllianceGetsStargatesOnlyAndTheGatesAreNotEvenRead(): void
    {
        $gateReads = 0;
        $distances = $this->distances([self::SYSTEM_A => [self::SYSTEM_D], self::SYSTEM_D => [self::SYSTEM_A]], $gateReads);

        $route = $distances->routeBetween($this->userWithMainCharacterInAlliance(null), self::SYSTEM_A, self::SYSTEM_D);

        $this->assertEquals(new JumpRoute(3, false), $route);
        $this->assertSame(0, $gateReads);
    }

    public function testUserWithoutMainCharacterGetsStargatesOnly(): void
    {
        $route = $this->distances([self::SYSTEM_A => [self::SYSTEM_D], self::SYSTEM_D => [self::SYSTEM_A]])
            ->routeBetween(new User(), self::SYSTEM_A, self::SYSTEM_D);

        $this->assertEquals(new JumpRoute(3, false), $route);
    }

    public function testGatesAreReadForTheAllianceOfTheMainCharacterWithinTheFreshnessLimit(): void
    {
        $readArguments = [];
        $distances = $this->distances([], $reads, $readArguments);

        $distances->routeBetween($this->userInAlliance(), self::SYSTEM_A, self::SYSTEM_D);

        $this->assertCount(1, $readArguments);
        $this->assertSame(self::USER_ALLIANCE_ID, $readArguments[0][0]);
        $this->assertEquals(new \DateTimeImmutable(self::GATE_FRESHNESS_LIMIT), $readArguments[0][1]);
    }

    public function testTheGatesAreReadOnceForAllTheQueriesOfAnAlliance(): void
    {
        $gateReads = 0;
        $distances = $this->distances([], $gateReads);

        $distances->routeBetween($this->userInAlliance(), self::SYSTEM_A, self::SYSTEM_D);
        $distances->routeBetween($this->userInAlliance(), self::SYSTEM_B, self::SYSTEM_C);

        $this->assertSame(1, $gateReads);
    }

    public function testResetForgetsTheGatesSoTheNextRequestReadsThemAgain(): void
    {
        $gateReads = 0;
        $distances = $this->distances([], $gateReads);
        $distances->routeBetween($this->userInAlliance(), self::SYSTEM_A, self::SYSTEM_D);

        $distances->reset();
        $distances->routeBetween($this->userInAlliance(), self::SYSTEM_A, self::SYSTEM_D);

        $this->assertSame(2, $gateReads);
    }

    private function userInAlliance(): User
    {
        return $this->userWithMainCharacterInAlliance(self::USER_ALLIANCE_ID);
    }

    private function userWithMainCharacterInAlliance(?int $allianceId): User
    {
        $character = (new Character())->setAllianceId($allianceId);
        $user = new User();
        $user->addCharacter($character);
        $user->setMainCharacter($character);

        return $user;
    }

    /**
     * @param array<int, list<int>> $gateGraph
     * @param list<array{0: ?int, 1: ?\DateTimeImmutable}> $readArguments
     */
    private function distances(array $gateGraph, ?int &$gateReads = null, array &$readArguments = []): UserJumpDistances
    {
        $stargates = $this->createStub(MapSolarSystemJumpRepository::class);
        $stargates->method('getAdjacencyList')->willReturn([
            self::SYSTEM_A => [self::SYSTEM_B],
            self::SYSTEM_B => [self::SYSTEM_A, self::SYSTEM_C],
            self::SYSTEM_C => [self::SYSTEM_B, self::SYSTEM_D],
            self::SYSTEM_D => [self::SYSTEM_C],
            self::SYSTEM_BEYOND_STARGATES => [],
        ]);

        $gateReads ??= 0;
        $gates = $this->createStub(AnsiblexJumpGateRepository::class);
        $gates->method('getAdjacencyList')->willReturnCallback(
            static function (?int $allianceId = null, ?\DateTimeImmutable $seenSince = null) use (&$gateReads, &$readArguments, $gateGraph): array {
                ++$gateReads;
                $readArguments[] = [$allianceId, $seenSince];

                return $gateGraph;
            },
        );

        return new UserJumpDistances($stargates, $gates, new MockClock(self::NOW));
    }
}
