<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class CorporationRoleCharacterAccess
{
    /**
     * @param ?list<string> $roles
     */
    public function __construct(
        public int $characterId,
        public string $name,
        public bool $isMain,
        public string $state,
        public ?array $roles,
    ) {
    }

    /**
     * @return array{characterId: int, name: string, isMain: bool, state: string, roles: ?list<string>}
     */
    public function toArray(): array
    {
        return [
            'characterId' => $this->characterId,
            'name' => $this->name,
            'isMain' => $this->isMain,
            'state' => $this->state,
            'roles' => $this->roles,
        ];
    }
}
