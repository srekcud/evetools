<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Service\Intel\Zkillboard\PilotKillmail;

final class HotdropHints
{
    public const string CYNO = 'cyno';
    public const string COVERT_CYNO = 'covert_cyno';
    public const string BLACK_OPS = 'black_ops';
    public const string CAPITAL = 'capital';
    public const array ALL = [self::CYNO, self::COVERT_CYNO, self::BLACK_OPS, self::CAPITAL];

    public const int MINIMUM_KILLMAILS = 2;
    public const int MAXIMUM_ATTACKERS = 18;
    public const int WINDOW_SECONDS = 7_776_000;

    private const string CYNO_GENERATOR_GROUP_NAME = 'Cynosural Field Generator';
    private const string COVERT_CYNO_GENERATOR_NAME_PREFIX = 'Covert ';
    private const string BLACK_OPS_GROUP_NAME = 'Black Ops';
    private const array CAPITAL_GROUP_NAMES = ['Carrier', 'Dreadnought', 'Force Auxiliary', 'Lancer Dreadnought', 'Supercarrier', 'Titan'];

    /**
     * @param list<PilotKillmail> $kills
     * @param list<PilotKillmail> $losses
     *
     * @return list<int>
     */
    public static function typeIdsToClassify(array $kills, array $losses, int $now): array
    {
        $typeIds = [];
        foreach ([...$kills, ...$losses] as $killmail) {
            if (!self::counts($killmail, $now)) {
                continue;
            }
            if (null !== $killmail->shipTypeId) {
                $typeIds[$killmail->shipTypeId] = $killmail->shipTypeId;
            }
            foreach ($killmail->highSlotTypeIds as $typeId) {
                $typeIds[$typeId] = $typeId;
            }
        }

        return array_values($typeIds);
    }

    /**
     * @param list<PilotKillmail> $kills
     * @param list<PilotKillmail> $losses
     * @param array<int, string> $groupNameByTypeId
     * @param array<int, string> $nameByTypeId
     *
     * @return array{hints: list<string>, unknownHints: list<string>}
     */
    public static function of(array $kills, array $losses, int $now, array $groupNameByTypeId, array $nameByTypeId): array
    {
        $counts = [self::CYNO => 0, self::COVERT_CYNO => 0, self::BLACK_OPS => 0, self::CAPITAL => 0];
        foreach ($losses as $loss) {
            if (!self::counts($loss, $now)) {
                continue;
            }
            foreach (self::cynoHintsOf($loss, $groupNameByTypeId, $nameByTypeId) as $hint) {
                ++$counts[$hint];
            }
        }
        foreach ([...$kills, ...$losses] as $killmail) {
            if (!self::counts($killmail, $now) || null === $killmail->shipTypeId) {
                continue;
            }
            $shipGroupName = $groupNameByTypeId[$killmail->shipTypeId] ?? null;
            if (self::BLACK_OPS_GROUP_NAME === $shipGroupName) {
                ++$counts[self::BLACK_OPS];
            }
            if (\in_array($shipGroupName, self::CAPITAL_GROUP_NAMES, true)) {
                ++$counts[self::CAPITAL];
            }
        }

        return [
            'hints' => array_values(array_filter(self::ALL, static fn (string $hint): bool => self::MINIMUM_KILLMAILS <= $counts[$hint])),
            'unknownHints' => self::unknownHintsOf($kills, $losses),
        ];
    }

    /**
     * @param list<PilotKillmail> $kills
     * @param list<PilotKillmail> $losses
     *
     * @return list<string>
     */
    public static function unknownHintsOf(array $kills, array $losses): array
    {
        if ([] === $kills && [] === $losses) {
            return self::ALL;
        }
        if ([] === $losses) {
            return [self::CYNO, self::COVERT_CYNO];
        }

        return [];
    }

    private static function counts(PilotKillmail $killmail, int $now): bool
    {
        return $killmail->attackerCount <= self::MAXIMUM_ATTACKERS && $now - self::WINDOW_SECONDS <= $killmail->killedAt;
    }

    /**
     * @param array<int, string> $groupNameByTypeId
     * @param array<int, string> $nameByTypeId
     *
     * @return list<string>
     */
    private static function cynoHintsOf(PilotKillmail $loss, array $groupNameByTypeId, array $nameByTypeId): array
    {
        $hints = [];
        foreach ($loss->highSlotTypeIds as $typeId) {
            if (self::CYNO_GENERATOR_GROUP_NAME !== ($groupNameByTypeId[$typeId] ?? null)) {
                continue;
            }
            $hints[str_starts_with($nameByTypeId[$typeId] ?? '', self::COVERT_CYNO_GENERATOR_NAME_PREFIX) ? self::COVERT_CYNO : self::CYNO] = true;
        }

        return array_keys($hints);
    }
}
