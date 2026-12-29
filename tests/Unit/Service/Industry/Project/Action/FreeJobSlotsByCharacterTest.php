<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Service\Industry\Project\Action\FreeJobSlotsByCharacter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FreeJobSlotsByCharacter::class)]
final class FreeJobSlotsByCharacterTest extends TestCase
{
    public function testNoCharacterMeansEmpty(): void
    {
        self::assertTrue((new FreeJobSlotsByCharacter())->isEmpty());
    }

    public function testManufacturingSlotsAloneAreNotEmpty(): void
    {
        self::assertFalse((new FreeJobSlotsByCharacter(['Alpha' => 1]))->isEmpty());
    }

    public function testReactionSlotsAloneAreNotEmpty(): void
    {
        self::assertFalse((new FreeJobSlotsByCharacter([], ['Alpha' => 1]))->isEmpty());
    }

    public function testSlotsAreChosenByActivity(): void
    {
        $slots = new FreeJobSlotsByCharacter(['Alpha' => 4], ['Bravo' => 2]);

        self::assertSame(['Bravo' => 2], $slots->of(true));
        self::assertSame(['Alpha' => 4], $slots->of(false));
    }
}
