<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Service\Intel\Zkillboard\PilotKillboardStats;

final class PilotHints
{
    public const string INTERDICTOR = 'interdictor';
    public const string GATE_CAMP = 'gate_camp';

    private const int INTERDICTOR_GROUP_ID = 541;
    private const int HEAVY_INTERDICTION_CRUISER_GROUP_ID = 894;
    private const int MINIMUM_LOCATION_KILLS_FOR_GATE_CAMP = 5;
    private const int GATE_CAMP_SHARE_DENOMINATOR = 2;

    /**
     * @return list<string>
     */
    public static function of(PilotKillboardStats $stats): array
    {
        $hints = [];
        if (self::flewAnInterdictionShip($stats)) {
            $hints[] = self::INTERDICTOR;
        }
        if (self::killsMostlyAtStargates($stats)) {
            $hints[] = self::GATE_CAMP;
        }

        return $hints;
    }

    private static function flewAnInterdictionShip(PilotKillboardStats $stats): bool
    {
        foreach ($stats->topShips as $ship) {
            if (\in_array($ship['groupId'], [self::INTERDICTOR_GROUP_ID, self::HEAVY_INTERDICTION_CRUISER_GROUP_ID], true) && 1 <= $ship['kills']) {
                return true;
            }
        }

        return false;
    }

    private static function killsMostlyAtStargates(PilotKillboardStats $stats): bool
    {
        return self::MINIMUM_LOCATION_KILLS_FOR_GATE_CAMP <= $stats->locationKills
            && $stats->locationKills <= $stats->stargateKills * self::GATE_CAMP_SHARE_DENOMINATOR;
    }
}
