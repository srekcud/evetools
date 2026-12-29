<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

final class CharacterSkillSchema
{
    public const array SOURCE = ['type' => 'string', 'enum' => ['esi', 'manual', 'none']];

    public const array SYNC_FAILURE = [
        'type' => 'object',
        'required' => ['characterName', 'reason', 'statusCode'],
        'properties' => [
            'characterName' => ['type' => 'string'],
            'reason' => [
                'type' => 'string',
                'enum' => [
                    'missing_token', 'missing_scope', 'authentication_required', 'esi_rate_limited',
                    'esi_unavailable', 'esi_error', 'sync_failed', 'no_director',
                ],
            ],
            'statusCode' => ['type' => ['integer', 'null']],
            'corporationId' => ['type' => 'integer'],
        ],
    ];
}
