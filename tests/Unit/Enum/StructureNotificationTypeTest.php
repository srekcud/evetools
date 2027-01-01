<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\StructureNotificationType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StructureNotificationType::class)]
#[Group('issue-2211')]
final class StructureNotificationTypeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function levelsAndTitles(): iterable
    {
        yield 'StructureUnderAttack' => ['StructureUnderAttack', 'critical', 'Structure under attack'];
        yield 'StructureDestroyed' => ['StructureDestroyed', 'critical', 'Structure destroyed'];
        yield 'StructureLostShields' => ['StructureLostShields', 'error', 'Structure shields lost'];
        yield 'StructureLostArmor' => ['StructureLostArmor', 'error', 'Structure armor lost'];
        yield 'StructureFuelAlert' => ['StructureFuelAlert', 'warning', 'Structure low on fuel'];
        yield 'StructureWentLowPower' => ['StructureWentLowPower', 'warning', 'Structure low power'];
        yield 'StructureServicesOffline' => ['StructureServicesOffline', 'warning', 'Structure services offline'];
        yield 'StructureUnanchoring' => ['StructureUnanchoring', 'warning', 'Structure unanchoring'];
        yield 'StructureAnchoring' => ['StructureAnchoring', 'info', 'Structure anchoring'];
    }

    #[DataProvider('levelsAndTitles')]
    public function testEsiTypeGivesItsNotificationLevelAndEnglishTitle(string $esiType, string $level, string $title): void
    {
        $type = StructureNotificationType::from($esiType);

        self::assertSame($level, $type->level());
        self::assertSame($title, $type->title());
    }
}
