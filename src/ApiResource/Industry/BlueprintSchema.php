<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

final class BlueprintSchema
{
    public const array CORPORATION_STATE = [
        'type' => 'string',
        'enum' => ['known', 'no_director', 'no_visibility'],
    ];

    public const array COUNT_BY_KIND = [
        'type' => 'object',
        'required' => ['bpo', 'bpc', 'bpr'],
        'properties' => [
            'bpo' => ['type' => 'integer'],
            'bpc' => ['type' => 'integer'],
            'bpr' => ['type' => 'integer'],
        ],
    ];

    public const array ENTRIES = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => [
                'typeId', 'name', 'kind', 'me', 'te', 'runs', 'scope', 'ownerName', 'locationId', 'divisionNumber',
                'divisionName', 'count', 'usedByRunningJob', 'productTypeId', 'productName',
            ],
            'properties' => [
                'typeId' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'kind' => ['type' => 'string', 'enum' => ['bpo', 'bpc', 'bpr']],
                'me' => ['type' => 'integer'],
                'te' => ['type' => 'integer'],
                'runs' => ['type' => ['integer', 'null']],
                'scope' => ['type' => 'string', 'enum' => ['personal', 'corporation']],
                'ownerName' => ['type' => ['string', 'null']],
                'locationId' => ['type' => 'integer'],
                'divisionNumber' => ['type' => ['integer', 'null']],
                'divisionName' => ['type' => ['string', 'null']],
                'count' => ['type' => 'integer'],
                'usedByRunningJob' => ['type' => 'boolean'],
                'productTypeId' => ['type' => ['integer', 'null']],
                'productName' => ['type' => ['string', 'null']],
            ],
        ],
    ];
}
