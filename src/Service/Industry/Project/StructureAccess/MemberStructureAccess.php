<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\StructureAccess;

use App\Entity\Character;
use App\Entity\User;
use App\Enum\StructureAccessStatus;
use App\Service\Memory\ReadScopeMemory;

final readonly class MemberStructureAccess
{
    private const string PROOFS_NAMESPACE = 'member-structure-proofs';

    public function __construct(
        private CharacterStructureAccessReader $reader,
        private ReadScopeMemory $memory,
    ) {
    }

    public function of(User $user, int $locationId): StructureAccessStatus
    {
        if (!StructureIds::isStructure($locationId)) {
            return StructureAccessStatus::Granted;
        }

        $characters = array_values($user->getCharacters()->toArray());
        if ([] === $characters) {
            return StructureAccessStatus::Unknown;
        }

        $proofs = $this->memory->remember(
            self::PROOFS_NAMESPACE,
            implode(',', array_map(static fn (Character $character): int => $character->getEveCharacterId(), $characters)),
            fn (): CharacterStructureProofs => $this->reader->proofsOf($characters),
        );

        $statuses = array_map(static fn (Character $character): StructureAccessStatus => $proofs->statusOf($character, $locationId), $characters);

        if (\in_array(StructureAccessStatus::Granted, $statuses, true)) {
            return StructureAccessStatus::Granted;
        }

        if ([StructureAccessStatus::Denied] === array_values(array_unique($statuses, SORT_REGULAR))) {
            return StructureAccessStatus::Denied;
        }

        return StructureAccessStatus::Unknown;
    }
}
