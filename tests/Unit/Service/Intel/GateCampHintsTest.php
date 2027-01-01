<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Service\Intel\GateCampHints;
use App\Service\Intel\Zkillboard\SystemKillmail;
use App\Service\Intel\Zkillboard\SystemKillmails;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(GateCampHints::class)]
#[Group('issue-2203')]
final class GateCampHintsTest extends TestCase
{
    private const int GATE_ID = 50_203_001;
    private const int STATION_ID = 60_203_001;
    private const int HIC_TYPE_ID = 9_203_001;
    private const int DICTOR_TYPE_ID = 9_203_002;
    private const int CRUISER_TYPE_ID = 9_203_003;
    private const int SMARTBOMB_TYPE_ID = 9_203_004;
    private const int AUTOCANNON_TYPE_ID = 9_203_005;
    private const array GROUP_NAMES = [
        self::HIC_TYPE_ID => 'Heavy Interdiction Cruiser',
        self::DICTOR_TYPE_ID => 'Interdictor',
        self::CRUISER_TYPE_ID => 'Cruiser',
        self::SMARTBOMB_TYPE_ID => 'Smart Bomb',
        self::AUTOCANNON_TYPE_ID => 'Projectile Weapon',
    ];

    public function testKillAtAStargateWithAHeavyInterdictionCruiserGivesInterdictorAndGateKill(): void
    {
        $killmails = $this->killmails([$this->killmail(self::GATE_ID, [[self::HIC_TYPE_ID, self::AUTOCANNON_TYPE_ID]])]);

        $this->assertSame(['interdictor', 'gate_kill'], GateCampHints::of($killmails, [self::GATE_ID], self::GROUP_NAMES));
    }

    public function testInterdictorGroupAloneGivesInterdictor(): void
    {
        $killmails = $this->killmails([$this->killmail(null, [[self::DICTOR_TYPE_ID, null]])]);

        $this->assertSame(['interdictor'], GateCampHints::of($killmails, [self::GATE_ID], self::GROUP_NAMES));
    }

    public function testSmartbombWeaponGivesSmartbombWhateverTheShip(): void
    {
        $killmails = $this->killmails([$this->killmail(self::STATION_ID, [[self::CRUISER_TYPE_ID, self::SMARTBOMB_TYPE_ID]])]);

        $this->assertSame(['smartbomb'], GateCampHints::of($killmails, [self::GATE_ID], self::GROUP_NAMES));
    }

    public function testKillAwayFromEveryStargateOfTheSystemIsNotAGateKill(): void
    {
        $killmails = $this->killmails([$this->killmail(self::STATION_ID, [[self::CRUISER_TYPE_ID, self::AUTOCANNON_TYPE_ID]])]);

        $this->assertSame([], GateCampHints::of($killmails, [self::GATE_ID], self::GROUP_NAMES));
    }

    public function testKillWithoutALocationIsNotAGateKill(): void
    {
        $killmails = $this->killmails([$this->killmail(null, [[self::CRUISER_TYPE_ID, null]])]);

        $this->assertSame([], GateCampHints::of($killmails, [self::GATE_ID], self::GROUP_NAMES));
    }

    public function testHintsAreMergedAcrossKillmailsAndOrderedInterdictorSmartbombGateKill(): void
    {
        $killmails = $this->killmails([
            $this->killmail(self::GATE_ID, [[self::CRUISER_TYPE_ID, null]]),
            $this->killmail(self::STATION_ID, [[self::CRUISER_TYPE_ID, self::SMARTBOMB_TYPE_ID]]),
            $this->killmail(self::STATION_ID, [[self::HIC_TYPE_ID, null]]),
        ]);

        $this->assertSame(['interdictor', 'smartbomb', 'gate_kill'], GateCampHints::of($killmails, [self::GATE_ID], self::GROUP_NAMES));
    }

    public function testAttackerTypesAbsentFromTheSdeAreNotClassified(): void
    {
        $killmails = $this->killmails([$this->killmail(null, [[self::HIC_TYPE_ID, self::SMARTBOMB_TYPE_ID]])]);

        $this->assertSame([], GateCampHints::of($killmails, [], []));
    }

    public function testTypeIdsToClassifyListsEachShipAndWeaponOnceAndSkipsMissingOnes(): void
    {
        $killmails = $this->killmails([
            $this->killmail(null, [[self::HIC_TYPE_ID, self::SMARTBOMB_TYPE_ID], [self::HIC_TYPE_ID, null], [null, null]]),
            $this->killmail(null, [[self::CRUISER_TYPE_ID, self::SMARTBOMB_TYPE_ID]]),
        ]);

        $this->assertSame([self::HIC_TYPE_ID, self::SMARTBOMB_TYPE_ID, self::CRUISER_TYPE_ID], GateCampHints::typeIdsToClassify($killmails));
    }

    /**
     * @param list<array{0: ?int, 1: ?int}> $attackers
     */
    private function killmail(?int $locationId, array $attackers): SystemKillmail
    {
        return new SystemKillmail(
            1_798_800_000,
            $locationId,
            array_map(static fn (array $attacker): array => ['shipTypeId' => $attacker[0], 'weaponTypeId' => $attacker[1]], $attackers),
        );
    }

    /**
     * @param list<SystemKillmail> $killmails
     */
    private function killmails(array $killmails): SystemKillmails
    {
        return new SystemKillmails(1_798_800_300, $killmails);
    }
}
