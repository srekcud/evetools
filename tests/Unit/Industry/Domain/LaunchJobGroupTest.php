<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\LaunchJobGroup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LaunchJobGroup::class)]
final class LaunchJobGroupTest extends TestCase
{
    public function testGroupWithACharacterKeepsItsThreeValuesInTheArrayForm(): void
    {
        self::assertSame(['characterName' => 'Alpha', 'runs' => 116, 'count' => 3], (new LaunchJobGroup('Alpha', 116, 3))->toArray());
    }

    public function testGroupWithoutSlotHasAnExplicitNullCharacterName(): void
    {
        self::assertSame(['characterName' => null, 'runs' => 347, 'count' => 1], (new LaunchJobGroup(null, 347, 1))->toArray());
    }
}
