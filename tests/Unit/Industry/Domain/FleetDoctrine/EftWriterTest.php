<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain\FleetDoctrine;

use App\Industry\Domain\FleetDoctrine\EftLine;
use App\Industry\Domain\FleetDoctrine\EftLineKind;
use App\Industry\Domain\FleetDoctrine\EftReader;
use App\Industry\Domain\FleetDoctrine\EftWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(EftWriter::class)]
#[Group('issue-2219')]
final class EftWriterTest extends TestCase
{
    public function testBlocksFollowTheSlotOrderWithABlankLineBetweenThemAndEachBlockIsSortedByIndex(): void
    {
        $eft = EftWriter::write('Rifter', 'Fit A', [
            $this->item('RigSlot0', 'Small Projectile Ambit Extension I'),
            $this->item('HiSlot1', 'Small Nosferatu I'),
            $this->item('ServiceSlot0', 'Standup Market Hub I'),
            $this->item('MedSlot0', 'Stasis Webifier I'),
            $this->item('SubSystemSlot0', 'Legion Offensive - Assault Optimization'),
            $this->item('LoSlot1', 'Small Armor Repairer I'),
            $this->item('HiSlot0', '200mm AutoCannon I'),
            $this->item('LoSlot0', 'Damage Control II'),
        ]);

        self::assertSame(
            "[Rifter, Fit A]\n"
            ."Damage Control II\nSmall Armor Repairer I\n\n"
            ."Stasis Webifier I\n\n"
            ."200mm AutoCannon I\nSmall Nosferatu I\n\n"
            ."Small Projectile Ambit Extension I\n\n"
            ."Legion Offensive - Assault Optimization\n\n"
            .'Standup Market Hub I',
            $eft,
        );
    }

    public function testDroneFighterAndCargoBlocksComeAfterTheSlotsAsNameAndQuantityLines(): void
    {
        $eft = EftWriter::write('Rifter', 'Fit A', [
            $this->item('Cargo', 'Nanite Repair Paste', quantity: 100, isCharge: true),
            $this->item('FighterBay', 'Templar II', quantity: 9),
            $this->item('DroneBay', 'Warrior I', quantity: 5),
            $this->item('LoSlot0', 'Damage Control II'),
        ]);

        self::assertSame(
            "[Rifter, Fit A]\nDamage Control II\n\nWarrior I x5\n\nTemplar II x9\n\nNanite Repair Paste x100",
            $eft,
        );
    }

    public function testChargeIsJoinedToTheModuleOfTheSameSlotWhateverTheOrderOfTheItems(): void
    {
        $eft = EftWriter::write('Rifter', 'Fit A', [
            $this->item('HiSlot0', 'EMP S', isCharge: true),
            $this->item('HiSlot1', 'Small Nosferatu I'),
            $this->item('HiSlot0', '200mm AutoCannon I'),
        ]);

        self::assertSame("[Rifter, Fit A]\n200mm AutoCannon I, EMP S\nSmall Nosferatu I", $eft);
    }

    public function testChargeWithoutAModuleInTheSameSlotIsDropped(): void
    {
        $eft = EftWriter::write('Rifter', 'Fit A', [
            $this->item('HiSlot0', '200mm AutoCannon I'),
            $this->item('HiSlot3', 'Phased Plasma S', isCharge: true),
        ]);

        self::assertSame("[Rifter, Fit A]\n200mm AutoCannon I", $eft);
    }

    public function testItemFlaggedInvalidIsWrittenAsAModuleLine(): void
    {
        $eft = EftWriter::write('Rifter', 'Fit A', [$this->item('Invalid', 'Damage Control II')]);

        self::assertSame("[Rifter, Fit A]\nDamage Control II", $eft);
    }

    public function testFitWithoutAnyItemIsJustItsHeader(): void
    {
        self::assertSame('[Rifter, Fit A]', EftWriter::write('Rifter', 'Fit A', []));
    }

    public function testSeveralInvalidItemsAndSeveralQuantityLinesAreAllWritten(): void
    {
        $eft = EftWriter::write('Rifter', 'Fit A', [
            $this->item('Invalid', 'Small Nosferatu I'),
            $this->item('Invalid', 'Damage Control II'),
            $this->item('DroneBay', 'Warrior I', quantity: 5),
            $this->item('DroneBay', 'Hobgoblin I', quantity: 2),
            $this->item('Cargo', 'Nanite Repair Paste', quantity: 100),
            $this->item('Cargo', 'Hail S', quantity: 400),
        ]);

        self::assertSame(
            "[Rifter, Fit A]\nSmall Nosferatu I\nDamage Control II\n\nWarrior I x5\nHobgoblin I x2\n\nNanite Repair Paste x100\nHail S x400",
            $eft,
        );
    }

    public function testTwoUnchargedItemsOfTheSameSlotAreBothWrittenAndTheChargeGoesToTheFirst(): void
    {
        $eft = EftWriter::write('Rifter', 'Fit A', [
            $this->item('HiSlot0', '200mm AutoCannon I'),
            $this->item('HiSlot0', 'Type #999999'),
            $this->item('HiSlot0', 'EMP S', isCharge: true),
        ]);

        self::assertSame("[Rifter, Fit A]\n200mm AutoCannon I, EMP S\nType #999999", $eft);
    }

    public function testLineBreaksOfTheFitNameCannotStartASecondFit(): void
    {
        $eft = EftWriter::write('Rifter', "Brawl\n[Rifter, Other]\r\n  v2 ", [$this->item('LoSlot0', 'Damage Control II')]);

        self::assertSame("[Rifter, Brawl [Rifter, Other] v2]\nDamage Control II", $eft);
        self::assertCount(1, EftReader::read($eft));
    }

    public function testTheTextIsReadBackByTheEftReaderWithTheHullTheNameAndTheLines(): void
    {
        $eft = EftWriter::write('Rifter', 'Fit A, v2', [
            $this->item('LoSlot0', 'Damage Control II'),
            $this->item('HiSlot0', '200mm AutoCannon I'),
            $this->item('HiSlot0', 'EMP S', isCharge: true),
            $this->item('DroneBay', 'Warrior I', quantity: 5),
            $this->item('Cargo', 'Nanite Repair Paste', quantity: 100, isCharge: true),
        ]);

        $fits = EftReader::read($eft);

        self::assertCount(1, $fits);
        self::assertSame(['Rifter', 'Fit A, v2', $eft], [$fits[0]->hullName, $fits[0]->name, $fits[0]->text]);
        self::assertEquals(
            [
                new EftLine('Damage Control II', EftLineKind::Module),
                new EftLine('200mm AutoCannon I', EftLineKind::Module),
                new EftLine('EMP S', EftLineKind::Charge),
                new EftLine('Warrior I', EftLineKind::Quantity, 5),
                new EftLine('Nanite Repair Paste', EftLineKind::Quantity, 100),
            ],
            $fits[0]->lines,
        );
    }

    /**
     * @return array{flag: string, typeName: string, isCharge: bool, quantity: int}
     */
    private function item(string $flag, string $typeName, int $quantity = 1, bool $isCharge = false): array
    {
        return ['flag' => $flag, 'typeName' => $typeName, 'isCharge' => $isCharge, 'quantity' => $quantity];
    }
}
