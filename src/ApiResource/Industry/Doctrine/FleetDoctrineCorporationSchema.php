<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

final class FleetDoctrineCorporationSchema
{
    public const array MISSING_SKILL = [
        'type' => 'object',
        'required' => ['skillId', 'skillName', 'requiredLevel'],
        'properties' => [
            'skillId' => ['type' => 'integer'],
            'skillName' => ['type' => ['string', 'null']],
            'requiredLevel' => ['type' => 'integer'],
        ],
    ];

    public const array PILOT = [
        'type' => 'object',
        'required' => ['characterId', 'characterName', 'verdict', 'missingSkills'],
        'properties' => [
            'characterId' => ['type' => 'integer'],
            'characterName' => ['type' => 'string'],
            'verdict' => ['type' => 'string', 'enum' => FleetDoctrineSchema::VERDICTS],
            'missingSkills' => ['type' => 'array', 'items' => self::MISSING_SKILL],
        ],
    ];

    public const array FIT = [
        'type' => 'object',
        'required' => ['id', 'name', 'hullTypeId', 'hullName', 'pilots', 'countByVerdict'],
        'properties' => [
            'id' => ['type' => 'string'],
            'name' => ['type' => 'string'],
            'hullTypeId' => ['type' => 'integer'],
            'hullName' => ['type' => 'string'],
            'pilots' => ['type' => 'array', 'items' => self::PILOT],
            'countByVerdict' => FleetDoctrineSchema::COUNT_BY_VERDICT,
        ],
    ];

    public const array CORPORATION = [
        'type' => 'object',
        'required' => ['corporationId', 'corporationName', 'fits'],
        'properties' => [
            'corporationId' => ['type' => 'integer'],
            'corporationName' => ['type' => 'string'],
            'fits' => ['type' => 'array', 'items' => self::FIT],
        ],
    ];

    public const array CORPORATIONS = ['type' => 'array', 'items' => self::CORPORATION];
}
