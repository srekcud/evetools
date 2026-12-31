<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

final class PriceSourceSchema
{
    public const array SOURCE = [
        'type' => 'object',
        'required' => ['market', 'side', 'method', 'coveragePercent'],
        'properties' => [
            'market' => ['type' => 'string', 'enum' => ['jita', 'structure', 'contracts']],
            'side' => ['type' => 'string', 'enum' => ['sell', 'buy', 'mix']],
            'method' => ['type' => 'string', 'enum' => ['weighted', 'lowest', 'median', 'percentile']],
            'coveragePercent' => ['type' => ['number', 'null']],
            'percentile' => ['type' => 'number'],
        ],
    ];

    public const array NULLABLE_SOURCE = [...self::SOURCE, 'type' => ['object', 'null']];

    public const array ASSUMPTIONS = [
        'type' => 'object',
        'required' => ['runs', 'materialEfficiency'],
        'properties' => [
            'runs' => ['type' => 'integer'],
            'materialEfficiency' => ['type' => 'integer'],
        ],
    ];

    public const array MATERIALS_AND_SALE = [
        'type' => 'object',
        'properties' => [
            'materials' => self::SOURCE,
            'sale' => self::NULLABLE_SOURCE,
            'assumptions' => self::ASSUMPTIONS,
        ],
    ];

    public const array PROFIT_MARGIN = [
        'type' => 'object',
        'properties' => [
            'materials' => self::SOURCE,
            'sale' => [
                'type' => 'object',
                'properties' => [
                    'jitaSell' => self::SOURCE,
                    'structureSell' => self::SOURCE,
                    'structureBuy' => self::SOURCE,
                    'contractSell' => self::SOURCE,
                ],
            ],
        ],
    ];

    public const array STOCKPILE_STATUS = [
        'type' => 'object',
        'properties' => [
            'stockValue' => self::NULLABLE_SOURCE,
            'deficitCost' => self::NULLABLE_SOURCE,
        ],
    ];

    public const array STOCKPILE_IMPORT = [
        'type' => 'object',
        'properties' => [
            'estimatedCost' => self::NULLABLE_SOURCE,
        ],
    ];
}
