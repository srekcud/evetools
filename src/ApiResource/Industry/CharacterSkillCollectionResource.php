<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;

class CharacterSkillCollectionResource
{
    /** @var CharacterSkillResource[] */
    #[ApiProperty(required: true)]
    public array $characters = [];

    #[ApiProperty(required: true)]
    public int $syncedCount = 0;

    /** @var list<array{characterName: string, reason: string, statusCode: int|null}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => CharacterSkillSchema::SYNC_FAILURE])]
    public array $failedCharacters = [];
}
