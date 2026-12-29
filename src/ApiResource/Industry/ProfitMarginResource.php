<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\ProfitMarginProvider;

#[ApiResource(
    shortName: 'IndustryProfitMargin',
    description: 'Profit margin analysis for manufacturing/reaction items',
    operations: [
        new Get(
            uriTemplate: '/industry/profit-margin/{typeId}',
            provider: ProfitMarginProvider::class,
            openapi: new Model\Operation(
                summary: 'Analyze profit margin',
                description: 'Computes production cost vs sell price for a manufacturable item',
                tags: ['Industry - Profit'],
                parameters: [
                    new Model\Parameter(name: 'typeId', in: 'path', required: true, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'runs', in: 'query', required: false, schema: ['type' => 'integer', 'default' => 1]),
                    new Model\Parameter(name: 'me', in: 'query', required: false, schema: ['type' => 'integer', 'default' => 10]),
                    new Model\Parameter(name: 'te', in: 'query', required: false, schema: ['type' => 'integer', 'default' => 20]),
                    new Model\Parameter(name: 'solarSystemId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'structureId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'decryptorTypeId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'relicTypeId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'inventorCharacterId', in: 'query', required: false, schema: ['type' => 'string', 'format' => 'uuid']),
                ],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProfitMarginResource
{
    private const array INVENTION_SCHEMA = [
        'type' => ['object', 'null'],
        'required' => [
            'relics', 'selectedRelicTypeId', 'baseProbability', 'unknownReason', 'datacores', 'datacoresCostPerAttempt',
            'inventor', 'selectedDecryptorTypeId', 'selectedDecryptorName', 'options',
        ],
        'properties' => [
            'relics' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['typeId', 'name', 'baseProbability', 'runs'],
                    'properties' => [
                        'typeId' => ['type' => 'integer'],
                        'name' => ['type' => ['string', 'null']],
                        'baseProbability' => ['type' => ['number', 'null']],
                        'runs' => ['type' => 'integer'],
                    ],
                ],
            ],
            'selectedRelicTypeId' => ['type' => ['integer', 'null']],
            'baseProbability' => ['type' => ['number', 'null']],
            'unknownReason' => [
                'type' => ['string', 'null'],
                'enum' => ['missing_invention_probability', 'missing_market_price', 'missing_inventor_skills', 'relic_not_chosen', null],
            ],
            'datacores' => ['type' => 'array', 'items' => ['type' => ['string', 'null']]],
            'datacoresCostPerAttempt' => ['type' => ['number', 'null']],
            'inventor' => [
                'type' => ['object', 'null'],
                'required' => ['characterId', 'characterName', 'skillsKnown'],
                'properties' => [
                    'characterId' => ['type' => 'string'],
                    'characterName' => ['type' => 'string'],
                    'skillsKnown' => ['type' => 'boolean'],
                ],
            ],
            'selectedDecryptorTypeId' => ['type' => ['integer', 'null']],
            'selectedDecryptorName' => ['type' => ['string', 'null']],
            'options' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => [
                        'decryptorTypeId', 'decryptorName', 'me', 'te', 'runs', 'probability', 'inventionCost',
                        'totalProductionCost', 'expectedAttempts', 'manufacturingJobs', 'decryptorCost', 'costPerUnit',
                        'costPerUnitDelta',
                    ],
                    'properties' => [
                        'decryptorTypeId' => ['type' => ['integer', 'null']],
                        'decryptorName' => ['type' => ['string', 'null']],
                        'me' => ['type' => 'integer'],
                        'te' => ['type' => 'integer'],
                        'runs' => ['type' => 'integer'],
                        'probability' => ['type' => ['number', 'null']],
                        'inventionCost' => ['type' => ['number', 'null']],
                        'totalProductionCost' => ['type' => ['number', 'null']],
                        'bestMargin' => ['type' => ['number', 'null']],
                        'expectedAttempts' => ['type' => ['number', 'null']],
                        'manufacturingJobs' => ['type' => 'integer'],
                        'decryptorCost' => ['type' => ['number', 'null']],
                        'costPerUnit' => ['type' => ['number', 'null']],
                        'costPerUnitDelta' => ['type' => ['number', 'null']],
                    ],
                ],
            ],
        ],
    ];

    #[ApiProperty(identifier: true, required: true)]
    public int $typeId;

    #[ApiProperty(required: true)]
    public ?string $typeName;

    #[ApiProperty(required: true)]
    public bool $isT2 = false;

    #[ApiProperty(required: true)]
    public int $runs = 1;

    #[ApiProperty(required: true)]
    public int $outputQuantity = 0;

    #[ApiProperty(required: true)]
    public int $outputPerRun = 1;

    #[ApiProperty(required: true)]
    public ?float $materialCost = null;

    /** @var list<array{typeId: int, typeName: ?string, quantity: float, unitPrice: float|null, totalPrice: float|null}> */
    #[ApiProperty(required: true)]
    public array $materials = [];

    #[ApiProperty(required: true)]
    public ?float $jobInstallCost = null;

    /** @var list<array{productTypeId: int, productName: ?string, activityType: string, runs: float, installCost: float|null, missingData: list<array{reason: string, typeId: ?int}>}> */
    #[ApiProperty(required: true)]
    public array $jobInstallSteps = [];

    #[ApiProperty(required: true)]
    public ?float $inventionCost = null;

    #[ApiProperty(required: true)]
    public ?float $totalCost = null;

    #[ApiProperty(required: true)]
    public ?float $costPerUnit = null;

    /** @var array<string, mixed>|null */
    #[ApiProperty(required: true, schema: self::INVENTION_SCHEMA)]
    public ?array $invention = null;

    /** @var array{jitaSell: float|null, jitaSellCoveragePercent: float|null, structureSell: float|null, structureBuy: float|null, contractSell: float|null, contractCount: int|null, structureId: int, structureName: string} */
    #[ApiProperty(required: true)]
    public array $sellPrices = [
        'jitaSell' => null,
        'jitaSellCoveragePercent' => null,
        'structureSell' => null,
        'structureBuy' => null,
        'contractSell' => null,
        'contractCount' => null,
        'structureId' => 0,
        'structureName' => '',
    ];

    #[ApiProperty(required: true)]
    public ?float $brokerFeeRate = null;

    #[ApiProperty(required: true)]
    public ?float $salesTaxRate = null;

    /** @var array<string, array{revenue: float, fees: float|null, profit: float|null, margin: float|null}|null> */
    #[ApiProperty(required: true)]
    public array $margins = [];

    #[ApiProperty(required: true)]
    public ?float $dailyVolume = null;

    /** @var list<array{reason: string, typeId: ?int}> */
    #[ApiProperty(required: true)]
    public array $missingData = [];

    /** @var list<array{reason: string, typeId: int, coveragePercent: float}> */
    #[ApiProperty(required: true)]
    public array $warnings = [];

    /** @var array{materials: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, sale: array{jitaSell: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, structureSell: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, structureBuy: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, contractSell: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}}}|array{} */
    #[ApiProperty(schema: PriceSourceSchema::PROFIT_MARGIN)]
    public array $priceSources = [];
}
