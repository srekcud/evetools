<?php

declare(strict_types=1);

namespace App\Service\Intel\Zkillboard;

final readonly class SystemKillmail
{
    /**
     * @param list<array{shipTypeId: ?int, weaponTypeId: ?int}> $attackers
     */
    public function __construct(
        public int $killedAt,
        public ?int $locationId,
        public array $attackers,
    ) {
    }
}
