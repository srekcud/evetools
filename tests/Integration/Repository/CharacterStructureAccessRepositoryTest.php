<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Character;
use App\Entity\CharacterStructureAccess;
use App\Enum\StructureAccessSource;
use App\Enum\StructureAccessStatus;
use App\Repository\CharacterStructureAccessRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(CharacterStructureAccessRepository::class)]
#[Group('issue-1543')]
final class CharacterStructureAccessRepositoryTest extends IntegrationTestCase
{
    private const int FIRST_STRUCTURE_ID = 1_040_000_001_000;
    private const int SECOND_STRUCTURE_ID = 1_040_000_002_000;

    private CharacterStructureAccessRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(CharacterStructureAccessRepository::class);
    }

    public function testEveryRowOfTheRequestedCharactersIsReturnedWhateverTheStructure(): void
    {
        $firstPilot = $this->createCharacter(null, 'Pilot A');
        $secondPilot = $this->createCharacter(null, 'Pilot B');
        $this->persistRow($firstPilot, self::FIRST_STRUCTURE_ID, StructureAccessStatus::Granted);
        $this->persistRow($firstPilot, self::SECOND_STRUCTURE_ID, StructureAccessStatus::Denied);
        $this->persistRow($secondPilot, self::FIRST_STRUCTURE_ID, StructureAccessStatus::Denied);
        $this->flushAndClear();

        $rows = $this->repository->findByCharacters([$this->reload($firstPilot), $this->reload($secondPilot)]);

        self::assertSame(
            $this->sorted([
                [$firstPilot->getId()->toRfc4122(), self::FIRST_STRUCTURE_ID, 'granted'],
                [$firstPilot->getId()->toRfc4122(), self::SECOND_STRUCTURE_ID, 'denied'],
                [$secondPilot->getId()->toRfc4122(), self::FIRST_STRUCTURE_ID, 'denied'],
            ]),
            $this->summarized($rows),
        );
    }

    public function testCharactersOutsideTheListAreIgnored(): void
    {
        $listed = $this->createCharacter(null, 'Pilot A');
        $unlisted = $this->createCharacter(null, 'Pilot B');
        $this->persistRow($listed, self::FIRST_STRUCTURE_ID, StructureAccessStatus::Granted);
        $this->persistRow($unlisted, self::FIRST_STRUCTURE_ID, StructureAccessStatus::Granted);
        $this->persistRow($unlisted, self::SECOND_STRUCTURE_ID, StructureAccessStatus::Denied);
        $this->flushAndClear();

        $rows = $this->repository->findByCharacters([$this->reload($listed)]);

        self::assertSame([[$listed->getId()->toRfc4122(), self::FIRST_STRUCTURE_ID, 'granted']], $this->summarized($rows));
    }

    public function testCharacterWithoutRowHasNothingToReturn(): void
    {
        $pilot = $this->createCharacter(null, 'Pilot A');
        $this->flushAndClear();

        self::assertSame([], $this->repository->findByCharacters([$this->reload($pilot)]));
    }

    public function testNoCharacterGivesNoRow(): void
    {
        $pilot = $this->createCharacter(null, 'Pilot A');
        $this->persistRow($pilot, self::FIRST_STRUCTURE_ID, StructureAccessStatus::Granted);
        $this->flushAndClear();

        self::assertSame([], $this->repository->findByCharacters([]));
    }

    private function persistRow(Character $character, int $structureId, StructureAccessStatus $status): void
    {
        $this->em->persist(new CharacterStructureAccess($character, $structureId, $status, StructureAccessSource::Esi, new \DateTimeImmutable('2026-03-02 08:00:00')));
    }

    private function reload(Character $character): Character
    {
        return $this->em->getReference(Character::class, $character->getId());
    }

    private function summarized(array $rows): array
    {
        return $this->sorted(array_map(
            static fn (CharacterStructureAccess $row): array => [$row->getCharacter()->getId()->toRfc4122(), $row->getStructureId(), $row->getStatus()->value],
            $rows,
        ));
    }

    private function sorted(array $summary): array
    {
        usort($summary, static fn (array $left, array $right): int => [$left[0], $left[1]] <=> [$right[0], $right[1]]);

        return $summary;
    }
}
