<?php

declare(strict_types=1);

namespace App\Enum;

enum StructureFuelStage: string
{
    case Week = 'week';
    case ThreeDays = 'three_days';
    case Day = 'day';
    case Empty = 'empty';

    private const float WEEK_THRESHOLD_DAYS = 7.0;
    private const float THREE_DAYS_THRESHOLD_DAYS = 3.0;
    private const float DAY_THRESHOLD_DAYS = 1.0;

    public static function fromFuelDays(?float $fuelDays): ?self
    {
        return match (true) {
            $fuelDays === null => null,
            $fuelDays <= 0.0 => self::Empty,
            $fuelDays < self::DAY_THRESHOLD_DAYS => self::Day,
            $fuelDays < self::THREE_DAYS_THRESHOLD_DAYS => self::ThreeDays,
            $fuelDays < self::WEEK_THRESHOLD_DAYS => self::Week,
            default => null,
        };
    }
}
