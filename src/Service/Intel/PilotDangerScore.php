<?php

declare(strict_types=1);

namespace App\Service\Intel;

final class PilotDangerScore
{
    public const string LEVEL_HIGH = 'high';
    public const string LEVEL_MEDIUM = 'medium';
    public const string LEVEL_LOW = 'low';

    private const int HIGH_LEVEL_FROM = 70;
    private const int MEDIUM_LEVEL_FROM = 30;
    private const float EXPERIENCE_WEIGHT = 40.0;
    private const float KILL_RATIO_WEIGHT = 30.0;
    private const float ACTIVITY_WEIGHT = 30.0;
    private const float DESTROYED_FOR_FULL_EXPERIENCE_DECADES = 3.0;
    private const float RECENT_KILLS_FOR_FULL_ACTIVITY = 10.0;

    public static function score(int $shipsDestroyed, int $shipsLost, int $recentKills): int
    {
        $engagements = $shipsDestroyed + $shipsLost;
        if (0 === $engagements) {
            throw new \InvalidArgumentException('A danger score needs at least one destroyed or lost ship');
        }

        $experience = min(1.0, log10(1 + $shipsDestroyed) / self::DESTROYED_FOR_FULL_EXPERIENCE_DECADES);
        $killRatio = $shipsDestroyed / $engagements;
        $activity = min(1.0, $recentKills / self::RECENT_KILLS_FOR_FULL_ACTIVITY);

        return (int) round(
            self::EXPERIENCE_WEIGHT * $experience
            + self::KILL_RATIO_WEIGHT * $killRatio
            + self::ACTIVITY_WEIGHT * $activity,
        );
    }

    public static function levelOf(int $score): string
    {
        return match (true) {
            self::HIGH_LEVEL_FROM <= $score => self::LEVEL_HIGH,
            self::MEDIUM_LEVEL_FROM <= $score => self::LEVEL_MEDIUM,
            default => self::LEVEL_LOW,
        };
    }
}
