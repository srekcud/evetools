<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

final class SlotSchema
{
    public const array CATEGORIES = ['manufacturing', 'reaction', 'science'];

    public const array JOB_ACTIVITIES = ['manufacturing', 'research_te', 'research_me', 'copying', 'reverse_engineering', 'invention', 'reaction', 'unknown'];

    public const array PROJECT_LINK = [
        'type' => ['object', 'null'],
        'required' => ['id', 'name'],
        'properties' => [
            'id' => ['type' => 'string'],
            'name' => ['type' => ['string', 'null']],
        ],
    ];

    private const array GLOBAL_USAGE = [
        'type' => 'object',
        'required' => ['used', 'max', 'percent'],
        'properties' => [
            'used' => ['type' => 'integer'],
            'max' => ['type' => 'integer'],
            'percent' => ['type' => 'number'],
        ],
    ];

    private const array CHARACTER_USAGE = [
        'type' => 'object',
        'required' => ['used', 'max'],
        'properties' => [
            'used' => ['type' => 'integer'],
            'max' => ['type' => ['integer', 'null']],
        ],
    ];

    private const array SUGGESTION = [
        'type' => ['object', 'null'],
        'required' => ['typeId', 'typeName', 'reason', 'project', 'runs'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'reason' => ['type' => ['string', 'null']],
            'project' => self::PROJECT_LINK,
            'runs' => ['type' => ['integer', 'null']],
            'stockByStation' => ['type' => 'array', 'items' => StockpileSchema::LOCATION],
        ],
    ];

    private const array JOB = [
        'type' => 'object',
        'required' => [
            'jobId', 'productTypeId', 'productTypeName', 'activityType', 'runs', 'progress', 'timeLeftSeconds',
            'facilityName', 'startDate', 'endDate', 'project',
        ],
        'properties' => [
            'jobId' => ['type' => 'integer'],
            'productTypeId' => ['type' => 'integer'],
            'productTypeName' => ['type' => ['string', 'null']],
            'activityType' => ['type' => 'string', 'enum' => self::JOB_ACTIVITIES],
            'runs' => ['type' => 'integer'],
            'progress' => ['type' => 'number'],
            'timeLeftSeconds' => ['type' => 'integer'],
            'facilityName' => ['type' => ['string', 'null']],
            'startDate' => ['type' => 'string'],
            'endDate' => ['type' => 'string'],
            'project' => self::PROJECT_LINK,
        ],
    ];

    private const array FREE_SLOT = [
        'type' => 'object',
        'required' => ['activityType', 'count', 'suggestion'],
        'properties' => [
            'activityType' => ['type' => 'string', 'enum' => self::CATEGORIES],
            'count' => ['type' => 'integer'],
            'suggestion' => self::SUGGESTION,
        ],
    ];

    public const array GLOBAL_KPIS = [
        'type' => 'object',
        'required' => self::CATEGORIES,
        'properties' => [
            'manufacturing' => self::GLOBAL_USAGE,
            'reaction' => self::GLOBAL_USAGE,
            'science' => self::GLOBAL_USAGE,
        ],
    ];

    public const array CHARACTERS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['characterId', 'characterName', 'isMain', 'slots', 'skillsUnknown', 'jobsStale', 'jobs', 'freeSlots'],
            'properties' => [
                'characterId' => ['type' => 'integer'],
                'characterName' => ['type' => 'string'],
                'isMain' => ['type' => 'boolean'],
                'slots' => [
                    'type' => 'object',
                    'required' => self::CATEGORIES,
                    'properties' => [
                        'manufacturing' => self::CHARACTER_USAGE,
                        'reaction' => self::CHARACTER_USAGE,
                        'science' => self::CHARACTER_USAGE,
                    ],
                ],
                'skillsUnknown' => ['type' => 'boolean'],
                'jobsStale' => ['type' => 'boolean'],
                'jobs' => ['type' => 'array', 'items' => self::JOB],
                'freeSlots' => ['type' => 'array', 'items' => self::FREE_SLOT],
            ],
        ],
    ];

    public const array RUNNING_CHARACTERS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['characterId', 'characterName', 'isMain', 'slots', 'skillsUnknown'],
            'properties' => [
                'characterId' => ['type' => 'integer'],
                'characterName' => ['type' => 'string'],
                'isMain' => ['type' => 'boolean'],
                'slots' => [
                    'type' => 'object',
                    'required' => self::CATEGORIES,
                    'properties' => [
                        'manufacturing' => self::CHARACTER_USAGE,
                        'reaction' => self::CHARACTER_USAGE,
                        'science' => self::CHARACTER_USAGE,
                    ],
                ],
                'skillsUnknown' => ['type' => 'boolean'],
            ],
        ],
    ];

    public const array TIMELINE = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['jobId', 'characterName', 'productTypeId', 'productTypeName', 'activityType', 'runs', 'timeLeftSeconds', 'endDate', 'project'],
            'properties' => [
                'jobId' => ['type' => 'integer'],
                'characterName' => ['type' => 'string'],
                'productTypeId' => ['type' => 'integer'],
                'productTypeName' => ['type' => ['string', 'null']],
                'activityType' => ['type' => 'string', 'enum' => self::JOB_ACTIVITIES],
                'runs' => ['type' => 'integer'],
                'timeLeftSeconds' => ['type' => 'integer'],
                'endDate' => ['type' => 'string'],
                'project' => self::PROJECT_LINK,
            ],
        ],
    ];
}
