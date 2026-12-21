<?php

declare(strict_types=1);

namespace App\Message;

final readonly class SyncUserBlueprints
{
    /** @param list<int>|null $corporationIds */
    public function __construct(
        public string $userId,
        public ?array $corporationIds = null,
    ) {
    }
}
