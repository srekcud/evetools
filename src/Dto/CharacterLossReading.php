<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\LossReadingStatus;

final readonly class CharacterLossReading
{
    /**
     * @param list<int> $lostShipTypeIds one entry per loss of the period
     */
    public function __construct(
        public int $eveCharacterId,
        public string $characterName,
        public LossReadingStatus $status,
        public array $lostShipTypeIds,
    ) {
    }
}
