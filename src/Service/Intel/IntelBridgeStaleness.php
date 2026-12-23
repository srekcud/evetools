<?php

declare(strict_types=1);

namespace App\Service\Intel;

final class IntelBridgeStaleness
{
    public static function isStale(bool $isActive, ?\DateTimeImmutable $lastSeenAt, \DateTimeImmutable $now): bool
    {
        return false;
    }
}
