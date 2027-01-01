<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Service\Intel\Zkillboard\PilotKillmail;

final class PilotCombatProfile
{
    public const int MINIMUM_KILLMAILS = 5;
    public const int HOURS_PER_DAY = 24;
    public const int MAXIMUM_LISTED = 3;

    private const int SECONDS_PER_HOUR = 3600;
    private const int PERCENT = 100;

    /**
     * @param list<PilotKillmail> $kills
     *
     * @return array{killCount: int, soloPercentage: int, averageGangSize: float, hourlyKills: list<int>, systems: list<array{solarSystemId: int, kills: int}>, ships: list<array{shipTypeId: int, kills: int}>}|null
     */
    public static function of(array $kills): ?array
    {
        $killCount = \count($kills);
        if ($killCount < self::MINIMUM_KILLMAILS) {
            return null;
        }

        $soloKills = 0;
        $attackers = 0;
        $hourlyKills = array_fill(0, self::HOURS_PER_DAY, 0);
        foreach ($kills as $kill) {
            $soloKills += $kill->solo ? 1 : 0;
            $attackers += $kill->attackerCount;
            ++$hourlyKills[self::utcHourOf($kill->killedAt)];
        }

        return [
            'killCount' => $killCount,
            'soloPercentage' => (int) round(self::PERCENT * $soloKills / $killCount),
            'averageGangSize' => round($attackers / $killCount, 1),
            'hourlyKills' => array_values($hourlyKills),
            'systems' => array_map(
                static fn (array $system): array => ['solarSystemId' => $system['id'], 'kills' => $system['kills']],
                self::mostFrequent($kills, static fn (PilotKillmail $kill): int => $kill->solarSystemId),
            ),
            'ships' => array_map(
                static fn (array $ship): array => ['shipTypeId' => $ship['id'], 'kills' => $ship['kills']],
                self::mostFrequent($kills, static fn (PilotKillmail $kill): ?int => $kill->shipTypeId),
            ),
        ];
    }

    private static function utcHourOf(int $timestamp): int
    {
        return intdiv($timestamp % (self::HOURS_PER_DAY * self::SECONDS_PER_HOUR), self::SECONDS_PER_HOUR);
    }

    /**
     * @param list<PilotKillmail> $kills
     * @param callable(PilotKillmail): ?int $keyOf
     *
     * @return list<array{id: int, kills: int, lastKilledAt: int}>
     */
    private static function mostFrequent(array $kills, callable $keyOf): array
    {
        $entries = [];
        foreach ($kills as $kill) {
            $id = $keyOf($kill);
            if (null === $id) {
                continue;
            }
            $entries[$id] ??= ['id' => $id, 'kills' => 0, 'lastKilledAt' => $kill->killedAt];
            ++$entries[$id]['kills'];
            $entries[$id]['lastKilledAt'] = max($entries[$id]['lastKilledAt'], $kill->killedAt);
        }

        $entries = array_values($entries);
        usort($entries, static fn (array $left, array $right): int => [$right['kills'], $right['lastKilledAt'], $left['id']] <=> [$left['kills'], $left['lastKilledAt'], $right['id']]);

        return \array_slice($entries, 0, self::MAXIMUM_LISTED);
    }
}
