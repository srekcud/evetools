<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\StructureAccess;

use App\Entity\Character;
use App\Enum\StructureAccessStatus;
use App\Enum\StructureResolutionStatus;
use App\Service\ESI\Structure\StructureResolver;

final readonly class StructureAccessProbe
{
    public const string REQUIRED_SCOPE = 'esi-universe.read_structures.v1';

    public function __construct(private StructureResolver $structureResolver)
    {
    }

    public function probe(Character $character, int $structureId): StructureAccessStatus
    {
        $token = $character->getEveToken();
        if (null === $token || !$token->hasScope(self::REQUIRED_SCOPE)) {
            return StructureAccessStatus::Unknown;
        }

        $structure = $this->structureResolver->fetch($structureId, $token);

        return match (true) {
            $structure->hasAnswered() => StructureAccessStatus::Granted,
            StructureResolutionStatus::NoAccess === $structure->status => StructureAccessStatus::Denied,
            default => StructureAccessStatus::Unknown,
        };
    }
}
