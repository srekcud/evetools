<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain\FleetDoctrine;

use App\Industry\Domain\FleetDoctrine\EftFit;
use App\Industry\Domain\FleetDoctrine\EftLine;
use App\Industry\Domain\FleetDoctrine\EftLineKind;
use App\Industry\Domain\FleetDoctrine\EftReader;
use App\Industry\Domain\FleetDoctrine\InvalidEft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(EftReader::class)]
#[CoversClass(EftFit::class)]
#[CoversClass(EftLine::class)]
#[Group('issue-2219')]
final class EftReaderTest extends TestCase
{
    public function testALineOfMoreThanTwoHundredAndFiftyFiveCharactersIsRefused(): void
    {
        $this->expectException(InvalidEft::class);

        EftReader::read("[Rifter, Fit A]\n".str_repeat('Damage Control II ', 20));
    }

    public function testALineOfTwoHundredAndFiftyFiveCharactersIsRead(): void
    {
        $name = str_repeat('a', 255);

        $fits = EftReader::read("[Rifter, Fit A]\n".$name);

        self::assertSame($name, $fits[0]->lines[0]->name);
    }

    public function testFitReadsTheHullTheNameTheModulesTheLoadedChargeAndTheDroneButKeepsTheCargoLineAsAQuantity(): void
    {
        $eft = "[Rifter, Fit A]\n200mm AutoCannon I, EMP S\nWarrior I x5\nNanite Repair Paste x100";

        $fits = EftReader::read($eft);

        self::assertCount(1, $fits);
        self::assertSame(['Rifter', 'Fit A', $eft], [$fits[0]->hullName, $fits[0]->name, $fits[0]->text]);
        self::assertEquals(
            [
                new EftLine('200mm AutoCannon I', EftLineKind::Module),
                new EftLine('EMP S', EftLineKind::Charge),
                new EftLine('Warrior I', EftLineKind::Quantity, 5),
                new EftLine('Nanite Repair Paste', EftLineKind::Quantity, 100),
            ],
            $fits[0]->lines,
        );
    }

    public function testFitNameWithCommasIsCutAtTheFirstComma(): void
    {
        $fits = EftReader::read("[Rifter, Fit A, v2]\nDamage Control II");

        self::assertSame(['Rifter', 'Fit A, v2'], [$fits[0]->hullName, $fits[0]->name]);
    }

    public function testPasteWithTwoHeadersGivesTwoFitsEachWithItsOwnTextAndLines(): void
    {
        $first = "[Rifter, Fit A]\n200mm AutoCannon I, EMP S";
        $second = "[Merlin, Fit B]\nSmall Shield Extender II\nHobgoblin I x2";

        $fits = EftReader::read($first."\n\n".$second);

        self::assertCount(2, $fits);
        self::assertSame([$first, $second], [$fits[0]->text, $fits[1]->text]);
        self::assertSame(['Merlin', 'Fit B'], [$fits[1]->hullName, $fits[1]->name]);
        self::assertEquals(
            [new EftLine('Small Shield Extender II', EftLineKind::Module), new EftLine('Hobgoblin I', EftLineKind::Quantity, 2)],
            $fits[1]->lines,
        );
    }

    public function testOfflineSuffixIsRemovedBeforeTheChargeIsSplitOff(): void
    {
        $fits = EftReader::read("[Rifter, Fit A]\nDamage Control II /OFFLINE\n200mm AutoCannon I, EMP S /OFFLINE");

        self::assertEquals(
            [
                new EftLine('Damage Control II', EftLineKind::Module),
                new EftLine('200mm AutoCannon I', EftLineKind::Module),
                new EftLine('EMP S', EftLineKind::Charge),
            ],
            $fits[0]->lines,
        );
    }

    public function testBlankLinesAndEmptySlotMarkersAreIgnoredAndTheSpacesOfANameAreNormalised(): void
    {
        $fits = EftReader::read("[Rifter, Fit A]\n\n[Empty High slot]\n  200mm   AutoCannon I ,  EMP   S \n[Empty Low slot]\n\nWarrior   I   x5\n");

        self::assertEquals(
            [
                new EftLine('200mm AutoCannon I', EftLineKind::Module),
                new EftLine('EMP S', EftLineKind::Charge),
                new EftLine('Warrior I', EftLineKind::Quantity, 5),
            ],
            $fits[0]->lines,
        );
    }

    public function testBlankLinesAndIndentedHeaderBeforeTheFirstFitAreTolerated(): void
    {
        $fits = EftReader::read("  \n\n  [Rifter, Fit A]  \nDamage Control II");

        self::assertCount(1, $fits);
        self::assertSame(['Rifter', 'Fit A'], [$fits[0]->hullName, $fits[0]->name]);
    }

    public function testTrailingSpacesOfALineAreNotKeptInTheStoredText(): void
    {
        $fits = EftReader::read("[Rifter, Fit A]\nDamage Control II   \nWarrior I x5");

        self::assertSame("[Rifter, Fit A]\nDamage Control II\nWarrior I x5", $fits[0]->text);
    }

    public function testIndentedEmptySlotMarkerIsIgnored(): void
    {
        $fits = EftReader::read("[Rifter, Fit A]\n   [Empty High slot]\nDamage Control II");

        self::assertEquals([new EftLine('Damage Control II', EftLineKind::Module)], $fits[0]->lines);
    }

    public function testChargeIsReadWhenNoSpaceFollowsTheComma(): void
    {
        $fits = EftReader::read("[Rifter, Fit A]\n200mm AutoCannon I,EMP S");

        self::assertEquals(
            [new EftLine('200mm AutoCannon I', EftLineKind::Module), new EftLine('EMP S', EftLineKind::Charge)],
            $fits[0]->lines,
        );
    }

    public function testCommaWithoutAModuleOrWithoutAChargeKeepsTheWholeLineAsOneModule(): void
    {
        $fits = EftReader::read("[Rifter, Fit A]\nDamage Control II,\n,EMP S");

        self::assertEquals(
            [new EftLine('Damage Control II,', EftLineKind::Module), new EftLine(',EMP S', EftLineKind::Module)],
            $fits[0]->lines,
        );
    }

    public function testEmptySlotMarkerIsNotAFitHeader(): void
    {
        $fits = EftReader::read("[Rifter, Fit A]\n[Empty High slot]\nDamage Control II");

        self::assertCount(1, $fits);
    }

    public function testTextWithoutAHeaderIsRefused(): void
    {
        $this->expectException(InvalidEft::class);

        EftReader::read("200mm AutoCannon I, EMP S\nWarrior I x5");
    }

    public function testEmptyTextIsRefused(): void
    {
        $this->expectException(InvalidEft::class);

        EftReader::read('');
    }

    public function testTextBeforeTheFirstHeaderIsRefused(): void
    {
        $this->expectException(InvalidEft::class);

        EftReader::read("Warrior I x5\n[Rifter, Fit A]\nDamage Control II");
    }

    public function testAQuantityLineKeepsItsCountAndAModuleLineCountsOne(): void
    {
        $fits = EftReader::read("[Rifter, Fit A]\nDamage Control II\nWarrior I x12\n200mm AutoCannon I, EMP S");

        self::assertSame([1, 12, 1, 1], array_map(static fn (EftLine $line): int => $line->quantity, $fits[0]->lines));
    }

    public function testAQuantityLineOfOneMillionIsReadAndOneOfMoreIsRefused(): void
    {
        $fits = EftReader::read("[Rifter, Fit A]\nNanite Repair Paste x1000000");

        self::assertSame(1_000_000, $fits[0]->lines[0]->quantity);

        $this->expectException(InvalidEft::class);

        EftReader::read("[Rifter, Fit A]\nNanite Repair Paste x1000001");
    }

    public function testStockNeedsListTheHullOnceThenEveryLineWithItsQuantityAndSkipsAZeroQuantity(): void
    {
        $fit = EftReader::read("[Rifter, Fit A]\n200mm AutoCannon I, EMP S\n200mm AutoCannon I\nWarrior I x5\nNanite Repair Paste x0")[0];

        self::assertSame(
            [
                ['name' => 'Rifter', 'quantity' => 1],
                ['name' => '200mm AutoCannon I', 'quantity' => 1],
                ['name' => 'EMP S', 'quantity' => 1],
                ['name' => '200mm AutoCannon I', 'quantity' => 1],
                ['name' => 'Warrior I', 'quantity' => 5],
            ],
            $fit->stockNeeds(),
        );
    }
}
