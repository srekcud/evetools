<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

final readonly class CharacterFittingsReport
{
    /**
     * @param list<array{fittingId: int, name: string, hullTypeId: int, hullName: string, itemCount: int, eft: string}> $fittings
     */
    public function __construct(
        public int $characterId,
        public string $characterName,
        public string $status,
        public array $fittings,
    ) {
    }
}
