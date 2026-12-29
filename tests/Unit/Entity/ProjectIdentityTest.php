<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\ProjectIdentity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectIdentity::class)]
#[Group('issue-1934')]
final class ProjectIdentityTest extends TestCase
{
    private const int MAXIMUM_NAME_LENGTH = 255;

    public function testAnUnnamedIdentityHasNoNameAndNoNotes(): void
    {
        $identity = ProjectIdentity::unnamed();

        self::assertNull($identity->getName());
        self::assertNull($identity->getNotes());
    }

    public function testTheMaximumNameLengthIsTheColumnLength(): void
    {
        self::assertSame(self::MAXIMUM_NAME_LENGTH, ProjectIdentity::MAXIMUM_NAME_LENGTH);
    }

    public function testRenamingTrimsTheSurroundingWhitespaceOfTheName(): void
    {
        $identity = ProjectIdentity::unnamed()->renamed('  Ishtar batch ');

        self::assertSame('Ishtar batch', $identity->getName());
    }

    public function testRenamingToABlankNameGivesNoName(): void
    {
        self::assertNull(ProjectIdentity::unnamed()->renamed('   ')->getName());
    }

    public function testRenamingToAnEmptyNameGivesNoName(): void
    {
        self::assertNull(ProjectIdentity::unnamed()->renamed('')->getName());
    }

    public function testRenamingToNullGivesNoName(): void
    {
        self::assertNull(ProjectIdentity::unnamed()->renamed('Ishtar batch')->renamed(null)->getName());
    }

    public function testANameOfTheMaximumLengthIsAccepted(): void
    {
        $name = str_repeat('a', self::MAXIMUM_NAME_LENGTH);

        self::assertSame($name, ProjectIdentity::unnamed()->renamed($name)->getName());
    }

    public function testANameOneCharacterOverTheMaximumLengthIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectIdentity::unnamed()->renamed(str_repeat('a', self::MAXIMUM_NAME_LENGTH + 1));
    }

    public function testTheNameLengthIsCountedInCharactersNotInBytes(): void
    {
        $name = str_repeat('é', self::MAXIMUM_NAME_LENGTH);

        self::assertSame($name, ProjectIdentity::unnamed()->renamed($name)->getName());
    }

    public function testAMultibyteNameOneCharacterOverTheMaximumLengthIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectIdentity::unnamed()->renamed(str_repeat('é', self::MAXIMUM_NAME_LENGTH + 1));
    }

    public function testRenamingKeepsTheNotes(): void
    {
        $identity = ProjectIdentity::unnamed()->renamed('A')->withNotes("Keep\nfuel")->renamed('B');

        self::assertSame('B', $identity->getName());
        self::assertSame("Keep\nfuel", $identity->getNotes());
    }

    public function testWritingNotesKeepsTheName(): void
    {
        $identity = ProjectIdentity::unnamed()->renamed('Ishtar batch')->withNotes('Haul to Jita');

        self::assertSame('Ishtar batch', $identity->getName());
        self::assertSame('Haul to Jita', $identity->getNotes());
    }

    public function testEmptyNotesGiveNoNotes(): void
    {
        self::assertNull(ProjectIdentity::unnamed()->withNotes('Haul to Jita')->withNotes('')->getNotes());
    }

    public function testNullNotesGiveNoNotes(): void
    {
        self::assertNull(ProjectIdentity::unnamed()->withNotes('Haul to Jita')->withNotes(null)->getNotes());
    }

    public function testBlankNotesAreKeptAsTheyAreWithoutTrimming(): void
    {
        self::assertSame('  ', ProjectIdentity::unnamed()->withNotes('  ')->getNotes());
    }

    public function testNotesAreKeptWithTheirSurroundingWhitespace(): void
    {
        self::assertSame(" Keep fuel\n", ProjectIdentity::unnamed()->withNotes(" Keep fuel\n")->getNotes());
    }

    public function testNotesLongerThanTheNameLimitAreAccepted(): void
    {
        $notes = str_repeat('n', 5_001);

        self::assertSame($notes, ProjectIdentity::unnamed()->withNotes($notes)->getNotes());
    }

    public function testRenamingReturnsANewIdentityAndLeavesTheOriginalUntouched(): void
    {
        $original = ProjectIdentity::unnamed()->renamed('Original')->withNotes('Original notes');

        $renamed = $original->renamed('Renamed');

        self::assertNotSame($original, $renamed);
        self::assertSame('Original', $original->getName());
        self::assertSame('Original notes', $original->getNotes());
        self::assertSame('Renamed', $renamed->getName());
    }

    public function testWritingNotesReturnsANewIdentityAndLeavesTheOriginalUntouched(): void
    {
        $original = ProjectIdentity::unnamed()->renamed('Original');

        $withNotes = $original->withNotes('New notes');

        self::assertNotSame($original, $withNotes);
        self::assertNull($original->getNotes());
        self::assertSame('New notes', $withNotes->getNotes());
    }
}
