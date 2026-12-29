<?php

declare(strict_types=1);

namespace App\Service\ESI;

use App\Enum\CorporationRoleStatus;
use App\Service\ESI\Dto\CorporationRoleCharacterAccess;

final readonly class CorporationRoleAccessState
{
    /**
     * @param list<CorporationRoleCharacterAccess> $characters
     */
    public function __construct(
        public CorporationRoleStatus $status,
        public string $requiredRole,
        public array $characters,
    ) {
    }

    /**
     * @return list<array{characterId: int, name: string, isMain: bool, state: string, roles: ?list<string>}>
     */
    public function characterRows(): array
    {
        return array_map(static fn (CorporationRoleCharacterAccess $character): array => $character->toArray(), $this->characters);
    }

    public function label(): string
    {
        return match ($this->status) {
            CorporationRoleStatus::Held => 'held',
            CorporationRoleStatus::RoleAbsent => 'role_missing',
            CorporationRoleStatus::ReconnectRequired => 'reconnect',
            CorporationRoleStatus::EsiError => 'esi_error',
        };
    }
}
