<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class CharacterKillmail
{
    public function __construct(
        public int $killmailId,
        public \DateTimeImmutable $killedAt,
        public ?int $victimCharacterId,
        public int $shipTypeId,
    ) {
    }
}
