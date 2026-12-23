<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\StructureAccess;

use App\Entity\Character;
use App\Entity\CharacterStructureAccess;
use App\Enum\StructureAccessStatus;

final readonly class CharacterStructureProofs
{
    /**
     * @param array<string, array<int, CharacterStructureAccess>> $rowsByCharacterAndStructure
     * @param array<string, array<int, \DateTimeImmutable>>       $latestJobEndsByCharacterAndStructure
     */
    public function __construct(
        private array $rowsByCharacterAndStructure,
        private array $latestJobEndsByCharacterAndStructure,
    ) {
    }

    public static function statusFrom(?CharacterStructureAccess $row, ?\DateTimeImmutable $latestJobEnd): StructureAccessStatus
    {
        if (null === $row) {
            return null === $latestJobEnd ? StructureAccessStatus::Unknown : StructureAccessStatus::Granted;
        }

        if (StructureAccessStatus::Granted === $row->getStatus()) {
            return StructureAccessStatus::Granted;
        }

        return null !== $latestJobEnd && $latestJobEnd >= $row->getCheckedAt() ? StructureAccessStatus::Granted : StructureAccessStatus::Denied;
    }

    public static function keyOf(Character $character): string
    {
        return $character->getId()?->toRfc4122() ?? throw new \LogicException('A character without identifier has no structure proof.');
    }

    public function statusOf(Character $character, int $structureId): StructureAccessStatus
    {
        $characterId = self::keyOf($character);

        return self::statusFrom(
            $this->rowsByCharacterAndStructure[$characterId][$structureId] ?? null,
            $this->latestJobEndsByCharacterAndStructure[$characterId][$structureId] ?? null,
        );
    }
}
