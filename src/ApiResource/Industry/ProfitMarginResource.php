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
    security: "is_granted('ROLE_USER')",
)]
class ProfitMarginResource
{
    #[ApiProperty(identifier: true)]
    public int $typeId;

    public ?string $typeName;

    public bool $isT2 = false;

    public int $runs = 1;

    public int $outputQuantity = 0;

    public int $outputPerRun = 1;

    public ?float $materialCost = null;

    /** @var list<array{typeId: int, typeName: ?string, quantity: float, unitPrice: float|null, totalPrice: float|null}> */
    public array $materials = [];

    public ?float $jobInstallCost = null;

    /** @var list<array{productTypeId: int, productName: ?string, activityType: string, runs: float, installCost: float|null, missingData: list<array{reason: string, typeId: ?int}>}> */
    public array $jobInstallSteps = [];

    public ?float $inventionCost = null;

    public ?float $totalCost = null;

    public ?float $costPerUnit = null;

    /** @var array<string, mixed>|null */
    public ?array $invention = null;

    /** @var array{jitaSell: float|null, jitaSellCoveragePercent: float|null, structureSell: float|null, structureBuy: float|null, contractSell: float|null, contractCount: int|null, structureId: int, structureName: string} */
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

    public ?float $brokerFeeRate = null;

    public ?float $salesTaxRate = null;

    /** @var array<string, array{revenue: float, fees: float|null, profit: float|null, margin: float|null}|null> */
    public array $margins = [];

    public ?float $dailyVolume = null;

    /** @var list<array{reason: string, typeId: ?int}> */
    public array $missingData = [];

    /** @var list<array{reason: string, typeId: int, coveragePercent: float}> */
    public array $warnings = [];

    /** @var array{materials: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, sale: array{jitaSell: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, structureSell: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, structureBuy: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, contractSell: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}}}|array{} */
    public array $priceSources = [];
}
