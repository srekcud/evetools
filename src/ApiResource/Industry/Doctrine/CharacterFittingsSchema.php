<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

use App\Enum\CharacterSyncFailureReason;

final class CharacterFittingsSchema
{
    public const array STATUSES = [
        'read',
        CharacterSyncFailureReason::MissingToken->value,
        CharacterSyncFailureReason::AuthenticationRequired->value,
        CharacterSyncFailureReason::MissingScope->value,
        CharacterSyncFailureReason::EsiRateLimited->value,
        CharacterSyncFailureReason::EsiUnavailable->value,
        CharacterSyncFailureReason::EsiError->value,
        CharacterSyncFailureReason::SyncFailed->value,
    ];

    public const array FITTING = [
        'type' => 'object',
        'required' => ['fittingId', 'name', 'hullTypeId', 'hullName', 'itemCount', 'eft'],
        'properties' => [
            'fittingId' => ['type' => 'integer'],
            'name' => ['type' => 'string'],
            'hullTypeId' => ['type' => 'integer'],
            'hullName' => ['type' => 'string'],
            'itemCount' => ['type' => 'integer'],
            'eft' => ['type' => 'string'],
        ],
    ];

    public const array CHARACTERS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['characterId', 'characterName', 'status', 'fittings'],
            'properties' => [
                'characterId' => ['type' => 'integer'],
                'characterName' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => self::STATUSES],
                'fittings' => ['type' => 'array', 'items' => self::FITTING],
            ],
        ],
    ];
}
