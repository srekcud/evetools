<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\PivotAdvisorProvider;

#[ApiResource(
    shortName: 'IndustryPivotAdvisor',
    description: 'Pivot Advisor - find alternative products using shared components',
    operations: [
        new Get(
            uriTemplate: '/industry/pivot-advisor/{typeId}',
            provider: PivotAdvisorProvider::class,
            openapi: new Model\Operation(
                summary: 'Analyze pivot options',
                description: 'Find alternative products sharing components with the source product',
                tags: ['Industry - Scanner'],
                parameters: [
                    new Model\Parameter(name: 'typeId', in: 'path', required: true, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'runs', in: 'query', required: false, schema: ['type' => 'integer', 'default' => 1]),
                    new Model\Parameter(name: 'solarSystemId', in: 'query', required: false, schema: ['type' => 'integer']),
                ],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class PivotAdvisorResource
{
    private const array STATION_STOCK_SCHEMA = [
        'type' => 'object',
        'required' => ['locationId', 'locationName', 'systemName', 'quantity'],
        'properties' => [
            'locationId' => ['type' => 'integer'],
            'locationName' => ['type' => 'string'],
            'systemName' => ['type' => ['string', 'null']],
            'quantity' => ['type' => 'integer'],
        ],
    ];

    private const array MATRIX_ROW_SCHEMA = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'inStock', 'stockByStation', 'candidates'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => ['string', 'null']],
            'inStock' => ['type' => 'integer'],
            'stockByStation' => ['type' => 'array', 'items' => self::STATION_STOCK_SCHEMA],
            'candidates' => [
                'type' => 'object',
                'additionalProperties' => [
                    'type' => 'object',
                    'required' => ['needed', 'status'],
                    'properties' => [
                        'needed' => ['type' => 'integer'],
                        'status' => ['type' => 'string', 'enum' => ['covered', 'partial', 'none']],
                    ],
                ],
            ],
        ],
    ];

    private const array SOURCE_PRODUCT_SCHEMA = [
        'type' => 'object',
        'required' => ['typeId', 'typeName', 'groupName', 'marginPercent', 'sellPrice', 'dailyVolume', 'keyComponents'],
        'properties' => [
            'typeId' => ['type' => 'integer'],
            'typeName' => ['type' => ['string', 'null']],
            'groupName' => ['type' => 'string'],
            'marginPercent' => ['type' => ['number', 'null']],
            'sellPrice' => ['type' => ['number', 'null']],
            'dailyVolume' => ['type' => ['number', 'null']],
            'keyComponents' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['typeId', 'typeName', 'inStock', 'stockByStation'],
                    'properties' => [
                        'typeId' => ['type' => 'integer'],
                        'typeName' => ['type' => ['string', 'null']],
                        'inStock' => ['type' => 'integer'],
                        'stockByStation' => ['type' => 'array', 'items' => self::STATION_STOCK_SCHEMA],
                    ],
                ],
            ],
            'unknownReason' => ['type' => ['string', 'null']],
            'missingPriceTypeIds' => ['type' => 'array', 'items' => ['type' => 'integer']],
            'priceSources' => PriceSourceSchema::MATERIALS_AND_SALE,
        ],
    ];

    #[ApiProperty(identifier: true, required: true)]
    public int $typeId;

    /** @var array{typeId: int, typeName: string|null, groupName: string, marginPercent: float|null, sellPrice: float|null, dailyVolume: float|null, keyComponents: list<array{typeId: int, typeName: string|null, inStock: int, stockByStation: list<array{locationId: int, locationName: string, systemName: string|null, quantity: int}>}>, unknownReason?: string|null, missingPriceTypeIds?: list<int>, priceSources?: array{materials: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, sale: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null, assumptions: array{runs: int, materialEfficiency: int}}}|array{} */
    #[ApiProperty(required: true, schema: self::SOURCE_PRODUCT_SCHEMA)]
    public array $sourceProduct = [];

    /** @var list<array{typeId: int, typeName: string|null, inStock: int, stockByStation: list<array{locationId: int, locationName: string, systemName: string|null, quantity: int}>, candidates: array<int, array{needed: int, status: string}>}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => self::MATRIX_ROW_SCHEMA])]
    public array $matrix = [];

    /** @var list<array{typeId: int, typeName: string|null, groupName: string, marginPercent: float|null, profitPerUnit: float|null, dailyVolume: float|null, coveragePercent: float|null, missingComponents: list<array{typeId: int, typeName: string|null, quantity: int, cost: float|null}>, additionalCost: float|null, estimatedProfit: float|null, score: float|null, unknownReason: string|null, missingPriceTypeIds: list<int>, priceSources: array{materials: array{market: string, side: string, method: string, coveragePercent: ?float}, sale: array{market: string, side: string, method: string, coveragePercent: ?float}|null, assumptions: array{runs: int, materialEfficiency: int}}}> */
    #[ApiProperty(required: true, schema: AnalysisSchema::PIVOT_CANDIDATES)]
    public array $candidates = [];

    /** @var list<int> */
    #[ApiProperty(required: true)]
    public array $matrixProductIds = [];

    #[ApiProperty(required: true, schema: ['type' => ['string', 'null'], 'enum' => ['ok', 'stale', 'never_synced', null]])]
    public ?string $assetsReadState = null;

    #[ApiProperty(required: true)]
    public int $assetsStaleAfterHours;
}
