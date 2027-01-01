<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Service\Intel\PilotCombatProfile;
use App\Service\Intel\Zkillboard\PilotKillmail;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PilotCombatProfile::class)]
#[Group('issue-2206')]
final class PilotCombatProfileTest extends TestCase
{
    private const int MIDNIGHT = 1_798_761_600;
    private const int HOUR = 3600;
    private const int SYSTEM_A = 30_002_206;
    private const int SYSTEM_B = 30_002_207;
    private const int SYSTEM_C = 30_002_208;
    private const int SYSTEM_D = 30_002_209;
    private const int SHIP_LOKI = 9_206_001;
    private const int SHIP_SABRE = 9_206_002;
    private const int SHIP_HECATE = 9_206_003;
    private const int SHIP_ERIS = 9_206_004;

    public function testFewerThanFiveKillsGiveNoProfileInsteadOfFigures(): void
    {
        $this->assertNull(PilotCombatProfile::of([]));
        $this->assertNull(PilotCombatProfile::of(\array_slice($this->sixKills(), 0, 4)));
    }

    public function testExactlyFiveKillsGiveAProfile(): void
    {
        $profile = PilotCombatProfile::of(\array_slice($this->sixKills(), 0, 5));

        $this->assertNotNull($profile);
        $this->assertSame(5, $profile['killCount']);
    }

    public function testSoloShareComesFromTheZkillboardSoloFlagAsARoundedPercentage(): void
    {
        $profile = PilotCombatProfile::of($this->sixKills());

        $this->assertNotNull($profile);
        $this->assertSame(6, $profile['killCount']);
        $this->assertSame(33, $profile['soloPercentage']);
    }

    public function testSoloShareRoundsHalfUpAndCanReachNoneAndAll(): void
    {
        $this->assertSame(0, PilotCombatProfile::of($this->killsWithSolo([false, false, false, false, false]))['soloPercentage']);
        $this->assertSame(100, PilotCombatProfile::of($this->killsWithSolo([true, true, true, true, true]))['soloPercentage']);
        $this->assertSame(67, PilotCombatProfile::of($this->killsWithSolo([true, true, true, true, false, false]))['soloPercentage']);
        $this->assertSame(17, PilotCombatProfile::of($this->killsWithSolo([true, false, false, false, false, false]))['soloPercentage']);
    }

    public function testAverageGangSizeIsTheMeanAttackerCountRoundedToOneDecimal(): void
    {
        $profile = PilotCombatProfile::of($this->sixKills());

        $this->assertNotNull($profile);
        $this->assertSame(5.0, $profile['averageGangSize']);
        $this->assertSame(1.4, PilotCombatProfile::of($this->killsWithAttackers([1, 1, 1, 2, 2]))['averageGangSize']);
        $this->assertSame(1.2, PilotCombatProfile::of($this->killsWithAttackers([1, 1, 1, 1, 1, 2]))['averageGangSize']);
        $this->assertSame(1.3, PilotCombatProfile::of($this->killsWithAttackers([1, 1, 1, 1, 2, 2]))['averageGangSize']);
    }

    public function testHourlyKillsCountTheUtcHourOfEachKillOverTwentyFourBuckets(): void
    {
        $profile = PilotCombatProfile::of($this->sixKills());

        $this->assertNotNull($profile);
        $this->assertCount(24, $profile['hourlyKills']);
        $expected = array_fill(0, 24, 0);
        $expected[0] = 2;
        $expected[3] = 1;
        $expected[14] = 2;
        $expected[23] = 1;
        $this->assertSame($expected, $profile['hourlyKills']);
    }

    public function testTheLastSecondOfAnHourBelongsToThatHour(): void
    {
        $kills = [
            $this->kill(self::MIDNIGHT + self::HOUR - 1, 1, false, self::SYSTEM_A, self::SHIP_LOKI),
            $this->kill(self::MIDNIGHT + self::HOUR, 1, false, self::SYSTEM_A, self::SHIP_LOKI),
            $this->kill(self::MIDNIGHT + 24 * self::HOUR - 1, 1, false, self::SYSTEM_A, self::SHIP_LOKI),
            $this->kill(self::MIDNIGHT + 24 * self::HOUR, 1, false, self::SYSTEM_A, self::SHIP_LOKI),
            $this->kill(self::MIDNIGHT + 5 * self::HOUR, 1, false, self::SYSTEM_A, self::SHIP_LOKI),
        ];

        $profile = PilotCombatProfile::of($kills);

        $this->assertNotNull($profile);
        $this->assertSame([2, 1, 0, 0, 0, 1], \array_slice($profile['hourlyKills'], 0, 6));
        $this->assertSame(1, $profile['hourlyKills'][23]);
    }

    public function testSystemsAndShipsAreListedByKillCountAndLimitedToThree(): void
    {
        $profile = PilotCombatProfile::of($this->sixKills());

        $this->assertNotNull($profile);
        $this->assertSame([
            ['solarSystemId' => self::SYSTEM_A, 'kills' => 3],
            ['solarSystemId' => self::SYSTEM_B, 'kills' => 2],
            ['solarSystemId' => self::SYSTEM_C, 'kills' => 1],
        ], $profile['systems']);
        $this->assertSame([
            ['shipTypeId' => self::SHIP_LOKI, 'kills' => 3],
            ['shipTypeId' => self::SHIP_SABRE, 'kills' => 2],
            ['shipTypeId' => self::SHIP_HECATE, 'kills' => 1],
        ], $profile['ships']);
    }

    public function testATieIsBrokenByTheMostRecentKillThenByTheLowestId(): void
    {
        $kills = [
            $this->kill(self::MIDNIGHT + 1, 1, false, self::SYSTEM_D, self::SHIP_ERIS),
            $this->kill(self::MIDNIGHT + 2, 1, false, self::SYSTEM_C, self::SHIP_HECATE),
            $this->kill(self::MIDNIGHT + 3, 1, false, self::SYSTEM_B, self::SHIP_SABRE),
            $this->kill(self::MIDNIGHT + 3, 1, false, self::SYSTEM_A, self::SHIP_LOKI),
            $this->kill(self::MIDNIGHT + 4, 1, false, self::SYSTEM_B, self::SHIP_SABRE),
            $this->kill(self::MIDNIGHT + 4, 1, false, self::SYSTEM_A, self::SHIP_LOKI),
        ];

        $profile = PilotCombatProfile::of($kills);

        $this->assertNotNull($profile);
        $this->assertSame([self::SYSTEM_A, self::SYSTEM_B, self::SYSTEM_C], array_column($profile['systems'], 'solarSystemId'));
        $this->assertSame([self::SHIP_LOKI, self::SHIP_SABRE, self::SHIP_HECATE], array_column($profile['ships'], 'shipTypeId'));
    }

    public function testTheMostRecentKillOfAnIdWinsAnEqualCountEvenWhenItIsReadBeforeAnOlderOne(): void
    {
        $kills = [
            $this->kill(self::MIDNIGHT + 1, 1, false, self::SYSTEM_A, self::SHIP_LOKI),
            $this->kill(self::MIDNIGHT + 2, 1, false, self::SYSTEM_A, self::SHIP_LOKI),
            $this->kill(self::MIDNIGHT + 6, 1, false, self::SYSTEM_B, self::SHIP_SABRE),
            $this->kill(self::MIDNIGHT + 5, 1, false, self::SYSTEM_B, self::SHIP_SABRE),
            $this->kill(self::MIDNIGHT + 7, 1, false, self::SYSTEM_C, self::SHIP_HECATE),
        ];

        $profile = PilotCombatProfile::of($kills);

        $this->assertNotNull($profile);
        $this->assertSame([self::SYSTEM_B, self::SYSTEM_A, self::SYSTEM_C], array_column($profile['systems'], 'solarSystemId'));
        $this->assertSame([self::SHIP_SABRE, self::SHIP_LOKI, self::SHIP_HECATE], array_column($profile['ships'], 'shipTypeId'));
    }

    public function testAKillWithoutAKnownShipCountsEverywhereButInTheShipList(): void
    {
        $kills = [...\array_slice($this->sixKills(), 0, 4), $this->kill(self::MIDNIGHT, 1, true, self::SYSTEM_A, null)];

        $profile = PilotCombatProfile::of($kills);

        $this->assertNotNull($profile);
        $this->assertSame(5, $profile['killCount']);
        $this->assertSame(4, array_sum(array_column($profile['ships'], 'kills')));
        $this->assertSame(5, array_sum($profile['hourlyKills']));
    }

    /**
     * @return list<PilotKillmail>
     */
    private function sixKills(): array
    {
        return [
            $this->kill(self::MIDNIGHT + 0 * self::HOUR + 10, 1, true, self::SYSTEM_A, self::SHIP_LOKI),
            $this->kill(self::MIDNIGHT + 0 * self::HOUR + 20, 12, false, self::SYSTEM_A, self::SHIP_LOKI),
            $this->kill(self::MIDNIGHT + 3 * self::HOUR, 3, false, self::SYSTEM_A, self::SHIP_SABRE),
            $this->kill(self::MIDNIGHT + 14 * self::HOUR, 6, true, self::SYSTEM_B, self::SHIP_LOKI),
            $this->kill(self::MIDNIGHT + 14 * self::HOUR + 59 * 60, 5, false, self::SYSTEM_B, self::SHIP_SABRE),
            $this->kill(self::MIDNIGHT + 23 * self::HOUR + 3599, 3, false, self::SYSTEM_C, self::SHIP_HECATE),
        ];
    }

    /**
     * @param list<bool> $solo
     *
     * @return list<PilotKillmail>
     */
    private function killsWithSolo(array $solo): array
    {
        return array_map(fn (bool $isSolo, int $index): PilotKillmail => $this->kill(self::MIDNIGHT + $index, 1, $isSolo, self::SYSTEM_A, self::SHIP_LOKI), $solo, array_keys($solo));
    }

    /**
     * @param list<int> $attackers
     *
     * @return list<PilotKillmail>
     */
    private function killsWithAttackers(array $attackers): array
    {
        return array_map(fn (int $count, int $index): PilotKillmail => $this->kill(self::MIDNIGHT + $index, $count, false, self::SYSTEM_A, self::SHIP_LOKI), $attackers, array_keys($attackers));
    }

    private function kill(int $killedAt, int $attackers, bool $solo, int $solarSystemId, ?int $shipTypeId): PilotKillmail
    {
        return new PilotKillmail($killedAt, $attackers, $shipTypeId, [], $solo, $solarSystemId);
    }
}
