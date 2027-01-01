<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

final class FleetDoctrineSchema
{
    public const array VERDICTS = ['can_fly', 'unknown', 'cannot_fly'];

    public const array COUNT_BY_VERDICT = [
        'type' => 'object',
        'required' => self::VERDICTS,
        'properties' => [
            'can_fly' => ['type' => 'integer'],
            'unknown' => ['type' => 'integer'],
            'cannot_fly' => ['type' => 'integer'],
        ],
    ];

    public const array ENTRY = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'kind'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'kind' => ['type' => 'string', 'enum' => ['module', 'charge', 'drone']],
        ],
    ];

    public const array REQUIREMENT = [
        'type' => 'object',
        'required' => ['skillId', 'skillName', 'level'],
        'properties' => [
            'skillId' => ['type' => 'integer'],
            'skillName' => ['type' => ['string', 'null']],
            'level' => ['type' => 'integer'],
        ],
    ];

    public const array GAP = [
        'type' => 'object',
        'required' => ['skillId', 'skillName', 'requiredLevel', 'heldLevel'],
        'properties' => [
            'skillId' => ['type' => 'integer'],
            'skillName' => ['type' => ['string', 'null']],
            'requiredLevel' => ['type' => 'integer'],
            'heldLevel' => ['type' => ['integer', 'null']],
        ],
    ];

    public const array PILOT = [
        'type' => 'object',
        'required' => ['characterId', 'characterName', 'verdict', 'gaps'],
        'properties' => [
            'characterId' => ['type' => 'integer'],
            'characterName' => ['type' => 'string'],
            'verdict' => ['type' => 'string', 'enum' => self::VERDICTS],
            'gaps' => ['type' => 'array', 'items' => self::GAP],
        ],
    ];

    public const array FIT = [
        'type' => 'object',
        'required' => ['id', 'name', 'hullTypeId', 'hullName', 'entries', 'unresolvedNames', 'requirements', 'pilots', 'countByVerdict'],
        'properties' => [
            'id' => ['type' => 'string'],
            'name' => ['type' => 'string'],
            'hullTypeId' => ['type' => 'integer'],
            'hullName' => ['type' => 'string'],
            'entries' => ['type' => 'array', 'items' => self::ENTRY],
            'unresolvedNames' => ['type' => 'array', 'items' => ['type' => 'string']],
            'requirements' => ['type' => 'array', 'items' => self::REQUIREMENT],
            'pilots' => ['type' => 'array', 'items' => self::PILOT],
            'countByVerdict' => self::COUNT_BY_VERDICT,
        ],
    ];

    public const array FITS = ['type' => 'array', 'items' => self::FIT];

    public const array SUMMARY_FIT = [
        'type' => 'object',
        'required' => ['id', 'name', 'hullTypeId', 'hullName', 'countByVerdict'],
        'properties' => [
            'id' => ['type' => 'string'],
            'name' => ['type' => 'string'],
            'hullTypeId' => ['type' => 'integer'],
            'hullName' => ['type' => 'string'],
            'countByVerdict' => self::COUNT_BY_VERDICT,
        ],
    ];

    public const array SUMMARY_FITS = ['type' => 'array', 'items' => self::SUMMARY_FIT];
}
