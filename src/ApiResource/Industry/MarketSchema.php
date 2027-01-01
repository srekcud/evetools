<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

final class MarketSchema
{
    public const array SELL_MARKETS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['key', 'name', 'unitPrice', 'coveragePercent', 'dailyVolume', 'volumeKind', 'feeRate', 'netUnitPrice', 'daysToSell'],
            'properties' => [
                'key' => ['type' => 'string', 'enum' => ['jita', 'capital']],
                'name' => ['type' => 'string'],
                'unitPrice' => ['type' => ['number', 'null']],
                'coveragePercent' => ['type' => ['number', 'null']],
                'dailyVolume' => ['type' => ['number', 'null']],
                'volumeKind' => ['type' => 'string', 'enum' => ['region_history', 'structure_estimate']],
                'feeRate' => ['type' => ['number', 'null']],
                'netUnitPrice' => ['type' => ['number', 'null']],
                'daysToSell' => ['type' => ['number', 'null']],
            ],
        ],
    ];

    public const array IMMEDIATE_SALE = [
        'type' => 'object',
        'required' => ['averageUnitPrice', 'coveragePercent', 'netUnitPrice'],
        'properties' => [
            'averageUnitPrice' => ['type' => ['number', 'null']],
            'coveragePercent' => ['type' => ['number', 'null']],
            'netUnitPrice' => ['type' => ['number', 'null']],
        ],
    ];

    public const array OPPORTUNITY_FREE_SLOTS = [
        'type' => ['object', 'null'],
        'required' => ['manufacturing', 'reaction'],
        'properties' => [
            'manufacturing' => ['type' => 'integer'],
            'reaction' => ['type' => 'integer'],
        ],
    ];

    public const array OPPORTUNITY_ROWS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => [
                'typeId', 'typeName', 'categoryLabel', 'market', 'sellPrice', 'dailyVolume', 'unitCost', 'profitPerUnit',
                'marginPercent', 'weeklyQuantity', 'limitedBy', 'weeklyProfit', 'iskPerSlotHour', 'missingSkills', 'groupHint', 'ownOnSale', 'ownPlannedUnsold',
            ],
            'properties' => [
                'typeId' => ['type' => 'integer'],
                'typeName' => ['type' => ['string', 'null']],
                'categoryLabel' => ['type' => 'string'],
                'market' => ['type' => 'string', 'enum' => ['jita', 'capital']],
                'sellPrice' => ['type' => 'number'],
                'dailyVolume' => ['type' => 'number'],
                'unitCost' => ['type' => 'number'],
                'profitPerUnit' => ['type' => 'number'],
                'marginPercent' => ['type' => ['number', 'null']],
                'weeklyQuantity' => ['type' => ['number', 'null']],
                'limitedBy' => ['type' => ['string', 'null'], 'enum' => ['market', 'capital', 'slots', null]],
                'weeklyProfit' => ['type' => ['number', 'null']],
                'iskPerSlotHour' => ['type' => ['number', 'null']],
                'missingSkills' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['skillId', 'name', 'level'],
                        'properties' => [
                            'skillId' => ['type' => 'integer'],
                            'name' => ['type' => ['string', 'null']],
                            'level' => ['type' => 'integer'],
                        ],
                    ],
                ],
                'groupHint' => ['type' => 'boolean'],
                'ownOnSale' => ['type' => 'integer'],
                'ownPlannedUnsold' => ['type' => 'integer'],
            ],
        ],
    ];
}
