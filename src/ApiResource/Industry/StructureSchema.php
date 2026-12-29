<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

final class StructureSchema
{
    public const array SECURITY_TYPES = ['highsec', 'lowsec', 'nullsec'];

    public const array STRUCTURE_TYPES = ['station', 'raitaru', 'azbel', 'sotiyo', 'athanor', 'tatara', 'engineering_complex', 'refinery'];

    public const array SECURITY_TYPE = ['type' => 'string', 'enum' => self::SECURITY_TYPES];

    public const array STRUCTURE_TYPE = ['type' => 'string', 'enum' => self::STRUCTURE_TYPES];

    public const array STRING_LIST = ['type' => 'array', 'items' => ['type' => 'string']];

    public const array RIG_OPTION = [
        'type' => 'object',
        'required' => ['name', 'bonus', 'category', 'size', 'targetCategories'],
        'properties' => [
            'name' => ['type' => 'string'],
            'bonus' => ['type' => 'number'],
            'timeBonus' => ['type' => 'number'],
            'costBonus' => ['type' => 'number'],
            'categoryBonuses' => ['type' => 'object', 'additionalProperties' => ['type' => 'number']],
            'category' => ['type' => 'string'],
            'size' => ['type' => 'string', 'enum' => ['M', 'L', 'XL']],
            'targetCategories' => self::STRING_LIST,
        ],
    ];

    public const array RIG_OPTIONS = [
        'type' => 'object',
        'required' => ['manufacturing', 'reaction'],
        'properties' => [
            'manufacturing' => ['type' => 'array', 'items' => self::RIG_OPTION],
            'reaction' => ['type' => 'array', 'items' => self::RIG_OPTION],
        ],
    ];

    public const array SHARED_CONFIG = [
        'type' => ['object', 'null'],
        'required' => [
            'securityType', 'structureType', 'rigs', 'facilityTaxRate', 'manufacturingMaterialBonus',
            'reactionMaterialBonus', 'manufacturingTimeBonus', 'reactionTimeBonus', 'unrecognisedRigs', 'hullToSpecify',
        ],
        'properties' => [
            'securityType' => self::SECURITY_TYPE,
            'structureType' => ['type' => 'string'],
            'rigs' => self::STRING_LIST,
            'facilityTaxRate' => ['type' => ['number', 'null']],
            'manufacturingMaterialBonus' => ['type' => 'number'],
            'reactionMaterialBonus' => ['type' => 'number'],
            'manufacturingTimeBonus' => ['type' => ['number', 'null']],
            'reactionTimeBonus' => ['type' => ['number', 'null']],
            'unrecognisedRigs' => self::STRING_LIST,
            'hullToSpecify' => ['type' => 'boolean'],
        ],
    ];

    public const array LIST_ENTRIES = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['name', 'locationId', 'solarSystemId', 'structureType', 'securityType', 'rigs', 'facilityTaxRate'],
            'properties' => [
                'name' => ['type' => 'string'],
                'locationId' => ['type' => ['integer', 'null']],
                'solarSystemId' => ['type' => ['integer', 'null']],
                'structureType' => ['type' => 'string'],
                'securityType' => ['type' => 'string'],
                'rigs' => self::STRING_LIST,
                'facilityTaxRate' => ['type' => ['number', 'null']],
            ],
        ],
    ];

    public const array IMPORT_LINES = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['index', 'name', 'locationId', 'status', 'errors'],
            'properties' => [
                'index' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'locationId' => ['type' => ['integer', 'null']],
                'status' => ['type' => 'string', 'enum' => [
                    StructureListImportResource::STATUS_CREATE,
                    StructureListImportResource::STATUS_UPDATE,
                    StructureListImportResource::STATUS_SKIP,
                    StructureListImportResource::STATUS_INVALID,
                ]],
                'errors' => self::STRING_LIST,
            ],
        ],
    ];
}
