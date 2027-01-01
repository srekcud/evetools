<?php

declare(strict_types=1);

namespace App\Service\Intel\Zkillboard;

final readonly class SystemKillmails
{
    /**
     * @param list<SystemKillmail> $killmails
     */
    public function __construct(
        public int $readAt,
        public array $killmails,
    ) {
    }
}
