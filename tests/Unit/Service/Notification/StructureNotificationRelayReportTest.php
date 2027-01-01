<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Notification;

use App\Service\Notification\StructureNotificationRelayReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StructureNotificationRelayReport::class)]
#[Group('issue-2211')]
final class StructureNotificationRelayReportTest extends TestCase
{
    public function testMergeAddsEveryCounterOfTheOtherReport(): void
    {
        $first = new StructureNotificationRelayReport(relayed: 3, duplicates: 5, stale: 7, ignoredUnknownType: 11, unreadable: 13, characters: 17, failedCharacters: 19);
        $second = new StructureNotificationRelayReport(relayed: 20, duplicates: 40, stale: 60, ignoredUnknownType: 80, unreadable: 100, characters: 120, failedCharacters: 140);

        $merged = $first->merge($second);

        self::assertEquals(
            new StructureNotificationRelayReport(relayed: 23, duplicates: 45, stale: 67, ignoredUnknownType: 91, unreadable: 113, characters: 137, failedCharacters: 159),
            $merged,
        );
        self::assertSame(3, $first->relayed);
    }
}
