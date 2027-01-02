<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

final class FleetDoctrineLossesSchema
{
    public const array STATUSES = ['read', 'partial', 'missing_scope', 'unavailable'];

    public const array HULL = [
        'type' => 'object',
        'required' => ['hullTypeId', 'hullName', 'losses', 'doctrineNames', 'inDoctrine'],
        'properties' => [
            'hullTypeId' => ['type' => 'integer'],
            'hullName' => ['type' => ['string', 'null']],
            'losses' => ['type' => 'integer'],
            'doctrineNames' => ['type' => 'array', 'items' => ['type' => 'string']],
            'inDoctrine' => ['type' => 'boolean'],
        ],
    ];

    public const array CHARACTER = [
        'type' => 'object',
        'required' => ['characterId', 'characterName', 'status', 'lossCount'],
        'properties' => [
            'characterId' => ['type' => 'integer'],
            'characterName' => ['type' => 'string'],
            'status' => ['type' => 'string', 'enum' => self::STATUSES],
            'lossCount' => ['type' => ['integer', 'null']],
        ],
    ];

    public const array TARGET = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'addedQuantity', 'targetQuantity'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'addedQuantity' => ['type' => 'integer'],
            'targetQuantity' => ['type' => 'integer'],
        ],
    ];
}
