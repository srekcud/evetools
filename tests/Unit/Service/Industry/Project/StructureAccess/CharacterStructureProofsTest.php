<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\StructureAccess;

use App\Entity\Character;
use App\Entity\CharacterStructureAccess;
use App\Enum\StructureAccessSource;
use App\Enum\StructureAccessStatus;
use App\Service\Industry\Project\StructureAccess\CharacterStructureProofs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(CharacterStructureProofs::class)]
#[Group('issue-1543')]
final class CharacterStructureProofsTest extends TestCase
{
    private const int KEEPSTAR_STRUCTURE_ID = 1_000_000_000_017;
    private const int AZBEL_STRUCTURE_ID = 1_040_000_000_023;
    private const string CHECKED_AT = '2026-11-20T10:00:00+00:00';

    public function testCharacterWithoutIdentifierHasNoStructureProof(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A character without identifier has no structure proof.');

        CharacterStructureProofs::keyOf(new Character());
    }

    public function testCharacterWithoutIdentifierCannotAskItsStatus(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A character without identifier has no structure proof.');

        (new CharacterStructureProofs([], []))->statusOf(new Character(), self::KEEPSTAR_STRUCTURE_ID);
    }

    public function testKeyOfACharacterIsItsIdentifierInRfc4122(): void
    {
        $character = $this->characterWithId('0199a1f0-0000-7000-8000-000000154301');

        self::assertSame('0199a1f0-0000-7000-8000-000000154301', CharacterStructureProofs::keyOf($character));
    }

    public function testNoRowAndNoJobIsUnknown(): void
    {
        self::assertSame(StructureAccessStatus::Unknown, CharacterStructureProofs::statusFrom(null, null));
    }

    public function testNoRowAndAFinishedJobIsGranted(): void
    {
        self::assertSame(StructureAccessStatus::Granted, CharacterStructureProofs::statusFrom(null, new \DateTimeImmutable(self::CHECKED_AT)));
    }

    public function testGrantedRowIsGrantedWithOrWithoutJob(): void
    {
        $row = $this->rowOf(StructureAccessStatus::Granted);

        self::assertSame(StructureAccessStatus::Granted, CharacterStructureProofs::statusFrom($row, null));
        self::assertSame(StructureAccessStatus::Granted, CharacterStructureProofs::statusFrom($row, new \DateTimeImmutable('2026-11-01T00:00:00+00:00')));
    }

    public function testDeniedRowWithoutJobIsDenied(): void
    {
        self::assertSame(StructureAccessStatus::Denied, CharacterStructureProofs::statusFrom($this->rowOf(StructureAccessStatus::Denied), null));
    }

    public function testDeniedRowWithAJobEndedOneSecondBeforeTheCheckIsDenied(): void
    {
        $status = CharacterStructureProofs::statusFrom($this->rowOf(StructureAccessStatus::Denied), new \DateTimeImmutable('2026-11-20T09:59:59+00:00'));

        self::assertSame(StructureAccessStatus::Denied, $status);
    }

    public function testDeniedRowWithAJobEndedExactlyAtTheCheckIsGranted(): void
    {
        $status = CharacterStructureProofs::statusFrom($this->rowOf(StructureAccessStatus::Denied), new \DateTimeImmutable(self::CHECKED_AT));

        self::assertSame(StructureAccessStatus::Granted, $status);
    }

    public function testDeniedRowWithAJobEndedOneSecondAfterTheCheckIsGranted(): void
    {
        $status = CharacterStructureProofs::statusFrom($this->rowOf(StructureAccessStatus::Denied), new \DateTimeImmutable('2026-11-20T10:00:01+00:00'));

        self::assertSame(StructureAccessStatus::Granted, $status);
    }

    public function testStatusOfReadsTheRowAndTheJobOfTheAskedCharacterAndStructureOnly(): void
    {
        $withDeniedRow = $this->characterWithId('0199a1f0-0000-7000-8000-000000154302');
        $withJob = $this->characterWithId('0199a1f0-0000-7000-8000-000000154303');
        $withoutProof = $this->characterWithId('0199a1f0-0000-7000-8000-000000154304');
        $deniedRow = $this->rowOf(StructureAccessStatus::Denied, $withDeniedRow, self::KEEPSTAR_STRUCTURE_ID);
        $proofs = new CharacterStructureProofs(
            [CharacterStructureProofs::keyOf($withDeniedRow) => [self::KEEPSTAR_STRUCTURE_ID => $deniedRow]],
            [CharacterStructureProofs::keyOf($withJob) => [self::AZBEL_STRUCTURE_ID => new \DateTimeImmutable(self::CHECKED_AT)]],
        );

        self::assertSame(StructureAccessStatus::Denied, $proofs->statusOf($withDeniedRow, self::KEEPSTAR_STRUCTURE_ID));
        self::assertSame(StructureAccessStatus::Unknown, $proofs->statusOf($withDeniedRow, self::AZBEL_STRUCTURE_ID));
        self::assertSame(StructureAccessStatus::Granted, $proofs->statusOf($withJob, self::AZBEL_STRUCTURE_ID));
        self::assertSame(StructureAccessStatus::Unknown, $proofs->statusOf($withJob, self::KEEPSTAR_STRUCTURE_ID));
        self::assertSame(StructureAccessStatus::Unknown, $proofs->statusOf($withoutProof, self::KEEPSTAR_STRUCTURE_ID));
    }

    private function characterWithId(string $id): Character
    {
        $character = new Character();
        (new \ReflectionProperty(Character::class, 'id'))->setValue($character, Uuid::fromString($id));

        return $character;
    }

    private function rowOf(StructureAccessStatus $status, ?Character $character = null, int $structureId = self::KEEPSTAR_STRUCTURE_ID): CharacterStructureAccess
    {
        return new CharacterStructureAccess($character ?? new Character(), $structureId, $status, StructureAccessSource::Esi, new \DateTimeImmutable(self::CHECKED_AT));
    }
}
