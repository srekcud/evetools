<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

final class AnalysisSchema
{
    public const array MISSING_DATA = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['reason', 'typeId'],
            'properties' => [
                'reason' => ['type' => 'string'],
                'typeId' => ['type' => ['integer', 'null']],
            ],
        ],
    ];

    public const array PARTIAL_PRICE_WARNINGS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => ['reason', 'typeId', 'coveragePercent'],
            'properties' => [
                'reason' => ['type' => 'string'],
                'typeId' => ['type' => 'integer'],
                'coveragePercent' => ['type' => 'number'],
            ],
        ],
    ];

    public const array BUY_VS_BUILD_COMPONENTS = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => [
                'typeId', 'typeName', 'quantity', 'stage', 'buildCost', 'buildMaterials', 'buildJobInstallCost',
                'buyCostJita', 'buyCostStructure', 'buyCostJitaCoveragePercent', 'verdict', 'savings', 'savingsPercent',
                'meUsed', 'runs', 'missingData', 'warnings', 'priceSources',
            ],
            'properties' => [
                'typeId' => ['type' => 'integer'],
                'typeName' => ['type' => ['string', 'null']],
                'quantity' => ['type' => 'integer'],
                'stage' => ['type' => 'string'],
                'buildCost' => ['type' => ['number', 'null']],
                'buildMaterials' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['typeId', 'typeName', 'quantity', 'unitPrice', 'totalPrice'],
                        'properties' => [
                            'typeId' => ['type' => 'integer'],
                            'typeName' => ['type' => ['string', 'null']],
                            'quantity' => ['type' => 'integer'],
                            'unitPrice' => ['type' => ['number', 'null']],
                            'totalPrice' => ['type' => ['number', 'null']],
                        ],
                    ],
                ],
                'buildJobInstallCost' => ['type' => ['number', 'null']],
                'buyCostJita' => ['type' => ['number', 'null']],
                'buyCostStructure' => ['type' => ['number', 'null']],
                'buyCostJitaCoveragePercent' => ['type' => ['number', 'null']],
                'verdict' => ['type' => 'string', 'enum' => ['build', 'buy', 'unknown']],
                'savings' => ['type' => ['number', 'null']],
                'savingsPercent' => ['type' => ['number', 'null']],
                'meUsed' => ['type' => 'integer'],
                'runs' => ['type' => 'integer'],
                'missingData' => self::MISSING_DATA,
                'warnings' => self::PARTIAL_PRICE_WARNINGS,
                'priceSources' => [
                    'type' => 'object',
                    'required' => ['build', 'buyJita', 'buyStructure'],
                    'properties' => [
                        'build' => PriceSourceSchema::SOURCE,
                        'buyJita' => PriceSourceSchema::SOURCE,
                        'buyStructure' => PriceSourceSchema::NULLABLE_SOURCE,
                    ],
                ],
            ],
        ],
    ];

    public const array PIVOT_CANDIDATES = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'required' => [
                'typeId', 'typeName', 'groupName', 'marginPercent', 'profitPerUnit', 'dailyVolume', 'coveragePercent',
                'missingComponents', 'additionalCost', 'estimatedProfit', 'score', 'unknownReason', 'missingPriceTypeIds',
                'priceSources',
            ],
            'properties' => [
                'typeId' => ['type' => 'integer'],
                'typeName' => ['type' => ['string', 'null']],
                'groupName' => ['type' => 'string'],
                'marginPercent' => ['type' => ['number', 'null']],
                'profitPerUnit' => ['type' => ['number', 'null']],
                'dailyVolume' => ['type' => ['number', 'null']],
                'coveragePercent' => ['type' => ['number', 'null']],
                'missingComponents' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['typeId', 'typeName', 'quantity', 'cost'],
                        'properties' => [
                            'typeId' => ['type' => 'integer'],
                            'typeName' => ['type' => ['string', 'null']],
                            'quantity' => ['type' => 'integer'],
                            'cost' => ['type' => ['number', 'null']],
                        ],
                    ],
                ],
                'additionalCost' => ['type' => ['number', 'null']],
                'estimatedProfit' => ['type' => ['number', 'null']],
                'score' => ['type' => ['number', 'null']],
                'unknownReason' => ['type' => ['string', 'null']],
                'missingPriceTypeIds' => ['type' => 'array', 'items' => ['type' => 'integer']],
                'priceSources' => PriceSourceSchema::MATERIALS_AND_SALE,
            ],
        ],
    ];
}
