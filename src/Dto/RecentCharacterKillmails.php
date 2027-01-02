<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class RecentCharacterKillmails
{
    /**
     * @param list<CharacterKillmail> $killmails newest first
     */
    public function __construct(
        public array $killmails,
        public bool $olderKillmailsMayExist,
    ) {
    }
}
