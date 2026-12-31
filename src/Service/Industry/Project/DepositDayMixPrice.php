<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

final readonly class DepositDayMixPrice
{
    private const float SIDES = 2.0;

    public static function of(?float $sellPercentile, ?float $buyPercentile): ?float
    {
        if (null === $sellPercentile || $sellPercentile <= 0) {
            return null;
        }

        if (null === $buyPercentile || $buyPercentile <= 0) {
            return $sellPercentile;
        }

        return ($sellPercentile + $buyPercentile) / self::SIDES;
    }
}
