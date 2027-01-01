<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

final class StockpileSchema
{
    public const array STAGES = ['raw_material', 'intermediate', 'component', 'final_product'];

    public const array LOCATION = [
        'type' => 'object',
        'required' => ['locationId', 'locationName', 'systemName', 'quantity'],
        'properties' => [
            'locationId' => ['type' => 'integer'],
            'locationName' => ['type' => 'string'],
            'systemName' => ['type' => ['string', 'null']],
            'quantity' => ['type' => 'integer'],
        ],
    ];

    public const array ITEM = [
        'type' => 'object',
        'required' => [
            'id', 'typeId', 'typeName', 'targetQuantity', 'remainingTargetQuantity', 'stock', 'percent', 'status',
            'unitPrice', 'stockValue', 'deficit', 'deficitCost', 'stage', 'sourceProductTypeId', 'inProduction', 'onSale', 'locations',
            'suggestedProjectRuns', 'priceSources',
        ],
        'properties' => [
            'id' => ['type' => 'string'],
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => 'string'],
            'targetQuantity' => ['type' => 'integer'],
            'remainingTargetQuantity' => ['type' => 'integer'],
            'stock' => ['type' => 'integer'],
            'percent' => ['type' => 'number'],
            'status' => ['type' => 'string', 'enum' => ['met', 'partial', 'critical']],
            'unitPrice' => ['type' => ['number', 'null']],
            'stockValue' => ['type' => ['number', 'null']],
            'deficit' => ['type' => 'integer'],
            'deficitCost' => ['type' => ['number', 'null']],
            'stage' => ['type' => 'string', 'enum' => self::STAGES],
            'sourceProductTypeId' => ['type' => ['integer', 'null']],
            'inProduction' => ['type' => 'integer'],
            'onSale' => ['type' => 'integer'],
            'locations' => ['type' => 'array', 'items' => self::LOCATION],
            'suggestedProjectRuns' => ['type' => ['integer', 'null']],
            'priceSources' => [
                'type' => 'object',
                'required' => ['stock', 'deficit'],
                'properties' => [
                    'stock' => PriceSourceSchema::NULLABLE_SOURCE,
                    'deficit' => PriceSourceSchema::NULLABLE_SOURCE,
                ],
            ],
        ],
    ];

    public const array INCOMING_SOURCES = [
        'type' => 'object',
        'required' => ['runningJobs', 'sellOrders', 'charactersToReconnect', 'jobsWithUnknownOutput'],
        'properties' => [
            'runningJobs' => ['type' => 'boolean'],
            'sellOrders' => ['type' => 'boolean'],
            'charactersToReconnect' => ['type' => 'array', 'items' => ['type' => 'string']],
            'jobsWithUnknownOutput' => ['type' => 'integer'],
        ],
    ];

    public const array STAGE_STATUS = [
        'type' => 'object',
        'required' => ['items', 'totalValue', 'healthPercent'],
        'properties' => [
            'items' => ['type' => 'array', 'items' => self::ITEM],
            'totalValue' => ['type' => ['number', 'null']],
            'healthPercent' => ['type' => 'number'],
        ],
    ];

    public const array STAGES_BY_NAME = [
        'type' => 'object',
        'required' => self::STAGES,
        'properties' => [
            'raw_material' => self::STAGE_STATUS,
            'intermediate' => self::STAGE_STATUS,
            'component' => self::STAGE_STATUS,
            'final_product' => self::STAGE_STATUS,
        ],
    ];

    public const array KPIS = [
        'type' => 'object',
        'required' => ['pipelineHealth', 'totalInvested', 'bottleneck', 'estOutput'],
        'properties' => [
            'pipelineHealth' => ['type' => 'number'],
            'totalInvested' => ['type' => ['number', 'null']],
            'bottleneck' => [
                'type' => ['object', 'null'],
                'required' => ['typeId', 'typeName', 'percent', 'blocksProducts'],
                'properties' => [
                    'typeId' => ['type' => 'integer'],
                    'typeName' => ['type' => 'string'],
                    'percent' => ['type' => 'number'],
                    'blocksProducts' => ['type' => 'integer'],
                ],
            ],
            'estOutput' => [
                'type' => 'object',
                'required' => ['ready', 'total', 'readyNames'],
                'properties' => [
                    'ready' => ['type' => 'integer'],
                    'total' => ['type' => 'integer'],
                    'readyNames' => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
            ],
        ],
    ];

    public const array IMPORT_STAGES = [
        'type' => 'object',
        'required' => self::STAGES,
        'properties' => [
            'raw_material' => self::IMPORT_ITEMS,
            'intermediate' => self::IMPORT_ITEMS,
            'component' => self::IMPORT_ITEMS,
            'final_product' => self::IMPORT_ITEMS,
        ],
    ];

    private const array IMPORT_ITEMS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['typeId', 'typeName', 'quantity', 'unitPrice', 'priceSource'],
            'properties' => [
                'typeId' => ['type' => 'integer'],
                'typeName' => ['type' => 'string'],
                'quantity' => ['type' => 'integer'],
                'unitPrice' => ['type' => ['number', 'null']],
                'priceSource' => PriceSourceSchema::NULLABLE_SOURCE,
            ],
        ],
    ];
}
