<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

final class BlacklistSchema
{
    public const array CATEGORY = [
        'type' => 'object',
        'required' => ['key', 'label', 'groupIds', 'blacklisted', 'partiallyBlacklisted'],
        'properties' => [
            'key' => ['type' => 'string'],
            'label' => ['type' => 'string'],
            'groupIds' => ['type' => 'array', 'items' => ['type' => 'integer']],
            'blacklisted' => ['type' => 'boolean'],
            'partiallyBlacklisted' => ['type' => 'boolean'],
        ],
    ];

    public const array ITEM = [
        'type' => 'object',
        'required' => ['typeId', 'typeName'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
        ],
    ];
}
