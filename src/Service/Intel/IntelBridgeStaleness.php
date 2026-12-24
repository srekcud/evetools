<?php

declare(strict_types=1);

namespace App\Service\Intel;

final class IntelBridgeStaleness
{
    private const string FRESHNESS_LIMIT = '-7 days';

    public static function isStale(bool $isActive, ?\DateTimeImmutable $lastSeenAt, \DateTimeImmutable $now): bool
    {
        return !$isActive || null === $lastSeenAt || $lastSeenAt < $now->modify(self::FRESHNESS_LIMIT);
    }
}
