<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

final class FactorySchema
{
    public const array ACCESS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['characterId', 'characterName', 'status'],
            'properties' => [
                'characterId' => ['type' => 'integer'],
                'characterName' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => ['granted', 'denied', 'unknown']],
            ],
        ],
    ];
}
