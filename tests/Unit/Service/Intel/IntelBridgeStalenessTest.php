<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Service\Intel\IntelBridgeStaleness;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IntelBridgeStaleness::class)]
#[Group('issue-1685')]
final class IntelBridgeStalenessTest extends TestCase
{
    private const string NOW = '2026-12-24 10:00:00';

    public function testInactiveBridgeIsStaleEvenWhenSeenAMomentAgo(): void
    {
        $now = new \DateTimeImmutable(self::NOW);

        $this->assertTrue(IntelBridgeStaleness::isStale(false, $now->modify('-1 hour'), $now));
    }

    public function testBridgeNeverSeenIsStale(): void
    {
        $this->assertTrue(IntelBridgeStaleness::isStale(true, null, new \DateTimeImmutable(self::NOW)));
    }

    public function testActiveBridgeIsStaleOnlyOnceItWasLastSeenMoreThanSevenDaysAgo(): void
    {
        $now = new \DateTimeImmutable(self::NOW);

        $this->assertFalse(IntelBridgeStaleness::isStale(true, $now->modify('-6 days'), $now));
        $this->assertTrue(IntelBridgeStaleness::isStale(true, $now->modify('-8 days'), $now));
    }
}
