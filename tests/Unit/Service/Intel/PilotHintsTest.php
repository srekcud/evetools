<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Service\Intel\PilotHints;
use App\Service\Intel\Zkillboard\PilotKillboardStats;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PilotHints::class)]
#[Group('issue-1671')]
final class PilotHintsTest extends TestCase
{
    private const int INTERDICTOR_GROUP_ID = 541;
    private const int HEAVY_INTERDICTION_CRUISER_GROUP_ID = 894;
    private const int ASSAULT_FRIGATE_GROUP_ID = 9_171;

    public function testShipOfTheInterdictorGroupGivesTheInterdictorHint(): void
    {
        $stats = $this->statsWith(topShips: [$this->ship(self::INTERDICTOR_GROUP_ID, 4)]);

        $this->assertSame(['interdictor'], PilotHints::of($stats));
    }

    public function testShipOfTheHeavyInterdictionCruiserGroupGivesTheInterdictorHint(): void
    {
        $stats = $this->statsWith(topShips: [$this->ship(self::ASSAULT_FRIGATE_GROUP_ID, 30), $this->ship(self::HEAVY_INTERDICTION_CRUISER_GROUP_ID, 1)]);

        $this->assertSame(['interdictor'], PilotHints::of($stats));
    }

    public function testInterdictorWithoutAnyKillGivesNoHint(): void
    {
        $stats = $this->statsWith(topShips: [$this->ship(self::INTERDICTOR_GROUP_ID, 0), $this->ship(self::ASSAULT_FRIGATE_GROUP_ID, 12)]);

        $this->assertSame([], PilotHints::of($stats));
    }

    public function testHalfOfTheLocationKillsAtStargatesGivesTheGateCampHint(): void
    {
        $this->assertSame(['gate_camp'], PilotHints::of($this->statsWith(stargateKills: 5, locationKills: 10)));
    }

    public function testJustUnderHalfOfTheLocationKillsAtStargatesGivesNoHint(): void
    {
        $this->assertSame([], PilotHints::of($this->statsWith(stargateKills: 4, locationKills: 9)));
    }

    public function testFiveLocationKillsAllAtStargatesGiveTheGateCampHint(): void
    {
        $this->assertSame(['gate_camp'], PilotHints::of($this->statsWith(stargateKills: 5, locationKills: 5)));
    }

    public function testFewerThanFiveLocationKillsNeverGiveTheGateCampHint(): void
    {
        $this->assertSame([], PilotHints::of($this->statsWith(stargateKills: 4, locationKills: 4)));
    }

    public function testNoLocationKillsAtAllGiveNoHint(): void
    {
        $this->assertSame([], PilotHints::of($this->statsWith(stargateKills: 0, locationKills: 0)));
    }

    public function testBothHintsComeInTheStableOrderInterdictorThenGateCamp(): void
    {
        $stats = $this->statsWith(topShips: [$this->ship(self::INTERDICTOR_GROUP_ID, 90)], stargateKills: 80, locationKills: 120);

        $this->assertSame(['interdictor', 'gate_camp'], PilotHints::of($stats));
    }

    /**
     * @return array{shipTypeId: int, shipName: string, groupId: int, groupName: string, kills: int}
     */
    private function ship(int $groupId, int $kills): array
    {
        return ['shipTypeId' => 9_171_000 + $groupId, 'shipName' => 'Ship of group '.$groupId, 'groupId' => $groupId, 'groupName' => 'Group '.$groupId, 'kills' => $kills];
    }

    /**
     * @param list<array{shipTypeId: int, shipName: string, groupId: int, groupName: string, kills: int}> $topShips
     */
    private function statsWith(array $topShips = [], int $stargateKills = 0, int $locationKills = 0): PilotKillboardStats
    {
        return new PilotKillboardStats(
            shipsDestroyed: 96,
            shipsLost: 41,
            recentKills: 5,
            topShips: $topShips,
            stargateKills: $stargateKills,
            locationKills: $locationKills,
        );
    }
}
