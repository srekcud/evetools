<?php

declare(strict_types=1);

namespace App\Industry\Domain\FleetDoctrine;

use App\Industry\Domain\SkillCoverage;

enum FlyingVerdict: string
{
    case CanFly = 'can_fly';
    case Unknown = 'unknown';
    case CannotFly = 'cannot_fly';

    public static function of(SkillCoverage $coverage, bool $hasUnresolvedNames): self
    {
        if ($coverage->knownMissingCount() > 0) {
            return self::CannotFly;
        }

        return $coverage->isCovered() && !$hasUnresolvedNames ? self::CanFly : self::Unknown;
    }

    public function rank(): int
    {
        return match ($this) {
            self::CanFly => 0,
            self::Unknown => 1,
            self::CannotFly => 2,
        };
    }
}
