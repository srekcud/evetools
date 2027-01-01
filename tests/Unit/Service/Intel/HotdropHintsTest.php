<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Service\Intel\HotdropHints;
use App\Service\Intel\Zkillboard\PilotKillmail;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(HotdropHints::class)]
#[Group('issue-2204')]
final class HotdropHintsTest extends TestCase
{
    private const int NOW = 1_798_804_800;
    private const int DAY_SECONDS = 86_400;
    private const int CYNO_TYPE_ID = 9_204_001;
    private const int COVERT_CYNO_TYPE_ID = 9_204_002;
    private const int ARMOUR_REPAIRER_TYPE_ID = 9_204_003;
    private const int BLACK_OPS_TYPE_ID = 9_204_010;
    private const int TITAN_TYPE_ID = 9_204_011;
    private const int CRUISER_TYPE_ID = 9_204_012;
    private const int UNREAD_TYPE_ID = 9_204_099;
    private const array GROUP_NAMES = [
        self::CYNO_TYPE_ID => 'Cynosural Field Generator',
        self::COVERT_CYNO_TYPE_ID => 'Cynosural Field Generator',
        self::ARMOUR_REPAIRER_TYPE_ID => 'Armor Repair Unit',
        self::BLACK_OPS_TYPE_ID => 'Black Ops',
        self::TITAN_TYPE_ID => 'Titan',
        self::CRUISER_TYPE_ID => 'Cruiser',
    ];
    private const array TYPE_NAMES = [
        self::CYNO_TYPE_ID => 'Cynosural Field Generator I',
        self::COVERT_CYNO_TYPE_ID => 'Covert Cynosural Field Generator I',
        self::ARMOUR_REPAIRER_TYPE_ID => 'Medium Armor Repairer I',
    ];

    public function testTwoLossesWithACynoGeneratorGiveCyno(): void
    {
        $losses = [$this->loss([self::CYNO_TYPE_ID]), $this->loss([self::ARMOUR_REPAIRER_TYPE_ID, self::CYNO_TYPE_ID])];

        $this->assertSame(['cyno'], $this->hintsOf([], $losses));
    }

    public function testOneLossWithACynoGeneratorGivesNothing(): void
    {
        $losses = [$this->loss([self::CYNO_TYPE_ID]), $this->loss([self::ARMOUR_REPAIRER_TYPE_ID])];

        $this->assertSame([], $this->hintsOf([], $losses));
    }

    public function testTwoLossesWithACovertCynoGeneratorGiveCovertCynoOnly(): void
    {
        $losses = [$this->loss([self::COVERT_CYNO_TYPE_ID]), $this->loss([self::COVERT_CYNO_TYPE_ID])];

        $this->assertSame(['covert_cyno'], $this->hintsOf([], $losses));
    }

    public function testOneCynoLossAndOneCovertCynoLossGiveNeitherBecauseEachHintNeedsTwoKillmails(): void
    {
        $losses = [$this->loss([self::CYNO_TYPE_ID]), $this->loss([self::COVERT_CYNO_TYPE_ID])];

        $this->assertSame([], $this->hintsOf([], $losses));
    }

    public function testBothGeneratorsOnEachOfTwoLossesGiveBothHintsInTheDocumentedOrder(): void
    {
        $losses = [$this->loss([self::COVERT_CYNO_TYPE_ID, self::CYNO_TYPE_ID]), $this->loss([self::CYNO_TYPE_ID, self::COVERT_CYNO_TYPE_ID])];

        $this->assertSame(['cyno', 'covert_cyno'], $this->hintsOf([], $losses));
    }

    public function testTheSameKillmailCountsOnceForAHintEvenWithTwoGenerators(): void
    {
        $losses = [$this->loss([self::CYNO_TYPE_ID, self::CYNO_TYPE_ID])];

        $this->assertSame([], $this->hintsOf([], $losses));
    }

    public function testTypeMissingFromTheSdeIsNeverCountedAsACynoGenerator(): void
    {
        $losses = [$this->loss([self::UNREAD_TYPE_ID]), $this->loss([self::UNREAD_TYPE_ID])];

        $this->assertSame([], $this->hintsOf([], $losses));
    }

    public function testTwoKillsFlyingABlackOpsShipGiveBlackOps(): void
    {
        $kills = [$this->kill(self::BLACK_OPS_TYPE_ID), $this->kill(self::BLACK_OPS_TYPE_ID)];

        $this->assertSame(['black_ops'], $this->hintsOf($kills, []));
    }

    public function testOneKillAndOneLossOnABlackOpsShipGiveBlackOps(): void
    {
        $this->assertSame(['black_ops'], $this->hintsOf([$this->kill(self::BLACK_OPS_TYPE_ID)], [$this->loss([], self::BLACK_OPS_TYPE_ID)]));
    }

    public function testOneBlackOpsKillGivesNothing(): void
    {
        $this->assertSame([], $this->hintsOf([$this->kill(self::BLACK_OPS_TYPE_ID), $this->kill(self::CRUISER_TYPE_ID)], []));
    }

    public function testKillWithNineteenAttackersIsIgnoredAndEighteenIsKept(): void
    {
        $this->assertSame([], $this->hintsOf([$this->kill(self::BLACK_OPS_TYPE_ID), $this->kill(self::BLACK_OPS_TYPE_ID, attackers: 19)], []));
        $this->assertSame(['black_ops'], $this->hintsOf([$this->kill(self::BLACK_OPS_TYPE_ID), $this->kill(self::BLACK_OPS_TYPE_ID, attackers: 18)], []));
    }

    public function testCynoLossToANineteenAttackersGangIsIgnored(): void
    {
        $losses = [$this->loss([self::CYNO_TYPE_ID]), $this->loss([self::CYNO_TYPE_ID], attackers: 19)];

        $this->assertSame([], $this->hintsOf([], $losses));
    }

    public function testKillWithoutTheShipOfThePilotCountsForNothing(): void
    {
        $this->assertSame([], $this->hintsOf([$this->kill(null), $this->kill(null)], []));
    }

    #[DataProvider('capitalShipGroups')]
    public function testTwoKillsFlyingACapitalShipGiveCapital(string $groupName): void
    {
        $capitalTypeId = 9_204_500;
        $kills = [$this->kill($capitalTypeId), $this->kill($capitalTypeId)];

        $result = HotdropHints::of($kills, [$this->loss([])], self::NOW, [$capitalTypeId => $groupName], []);

        $this->assertSame(['capital'], $result['hints']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function capitalShipGroups(): iterable
    {
        foreach (['Carrier', 'Dreadnought', 'Force Auxiliary', 'Lancer Dreadnought', 'Supercarrier', 'Titan'] as $groupName) {
            yield $groupName => [$groupName];
        }
    }

    public function testTitanAndCruiserKillsGiveCapitalOnlyWhenTwoKillmailsFlewACapital(): void
    {
        $this->assertSame([], $this->hintsOf([$this->kill(self::TITAN_TYPE_ID), $this->kill(self::CRUISER_TYPE_ID)], [$this->loss([])]));
        $this->assertSame(['capital'], $this->hintsOf([$this->kill(self::TITAN_TYPE_ID), $this->kill(self::CRUISER_TYPE_ID)], [$this->loss([], self::TITAN_TYPE_ID)]));
    }

    public function testKillmailOlderThanNinetyDaysIsIgnoredAndNinetyDaysIsKept(): void
    {
        $stale = $this->kill(self::BLACK_OPS_TYPE_ID, ageDays: 91);
        $edge = $this->kill(self::BLACK_OPS_TYPE_ID, ageDays: 90);

        $this->assertSame([], $this->hintsOf([$stale, $this->kill(self::BLACK_OPS_TYPE_ID)], []));
        $this->assertSame(['black_ops'], $this->hintsOf([$edge, $this->kill(self::BLACK_OPS_TYPE_ID)], []));
    }

    public function testNothingReadGivesAllFourHintsUnknownNotAbsent(): void
    {
        $this->assertSame(['hints' => [], 'unknownHints' => ['cyno', 'covert_cyno', 'black_ops', 'capital']], HotdropHints::of([], [], self::NOW, [], []));
    }

    public function testNoLossReadMakesTheCynoHintsUnknownWhileKillsStillSpeakForTheShips(): void
    {
        $result = HotdropHints::of([$this->kill(self::BLACK_OPS_TYPE_ID), $this->kill(self::BLACK_OPS_TYPE_ID)], [], self::NOW, self::GROUP_NAMES, self::TYPE_NAMES);

        $this->assertSame(['hints' => ['black_ops'], 'unknownHints' => ['cyno', 'covert_cyno']], $result);
    }

    public function testLossesReadLeaveNothingUnknownEvenWhenNoKillWasRead(): void
    {
        $result = HotdropHints::of([], [$this->loss([self::ARMOUR_REPAIRER_TYPE_ID])], self::NOW, self::GROUP_NAMES, self::TYPE_NAMES);

        $this->assertSame(['hints' => [], 'unknownHints' => []], $result);
    }

    public function testOnlyTheTypesOfTheKillmailsThatCountAreToBeClassified(): void
    {
        $kills = [$this->kill(self::BLACK_OPS_TYPE_ID), $this->kill(self::TITAN_TYPE_ID, attackers: 19), $this->kill(self::CRUISER_TYPE_ID, ageDays: 120), $this->kill(null)];
        $losses = [$this->loss([self::CYNO_TYPE_ID, self::COVERT_CYNO_TYPE_ID], self::CRUISER_TYPE_ID), $this->loss([self::CYNO_TYPE_ID, self::ARMOUR_REPAIRER_TYPE_ID], self::CRUISER_TYPE_ID, attackers: 40)];

        $this->assertEqualsCanonicalizing(
            [self::BLACK_OPS_TYPE_ID, self::CRUISER_TYPE_ID, self::CYNO_TYPE_ID, self::COVERT_CYNO_TYPE_ID],
            HotdropHints::typeIdsToClassify($kills, $losses, self::NOW),
        );
    }

    /**
     * @param list<PilotKillmail> $kills
     * @param list<PilotKillmail> $losses
     *
     * @return list<string>
     */
    private function hintsOf(array $kills, array $losses): array
    {
        return HotdropHints::of($kills, $losses, self::NOW, self::GROUP_NAMES, self::TYPE_NAMES)['hints'];
    }

    private function kill(?int $shipTypeId, int $attackers = 1, int $ageDays = 1): PilotKillmail
    {
        return new PilotKillmail(self::NOW - $ageDays * self::DAY_SECONDS, $attackers, $shipTypeId, [], false, 30_000_001);
    }

    /**
     * @param list<int> $highSlotTypeIds
     */
    private function loss(array $highSlotTypeIds, int $shipTypeId = self::CRUISER_TYPE_ID, int $attackers = 1): PilotKillmail
    {
        return new PilotKillmail(self::NOW - self::DAY_SECONDS, $attackers, $shipTypeId, $highSlotTypeIds, false, 30_000_001);
    }
}
