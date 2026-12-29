<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\BuyVsBuildProvider;

#[ApiResource(
    shortName: 'IndustryBuyVsBuild',
    description: 'Buy vs Build analysis for intermediate components',
    operations: [
        new Get(
            uriTemplate: '/industry/buy-vs-build/{typeId}',
            provider: BuyVsBuildProvider::class,
            openapi: new Model\Operation(
                summary: 'Analyze buy vs build',
                description: 'Determines whether intermediate components should be bought or built for a product',
                tags: ['Industry - Scanner'],
                parameters: [
                    new Model\Parameter(name: 'typeId', in: 'path', required: true, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'runs', in: 'query', required: false, schema: ['type' => 'integer', 'default' => 1]),
                    new Model\Parameter(name: 'me', in: 'query', required: false, schema: ['type' => 'integer', 'default' => 10]),
                    new Model\Parameter(name: 'solarSystemId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'structureId', in: 'query', required: false, schema: ['type' => 'integer']),
                ],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class BuyVsBuildResource
{
    #[ApiProperty(identifier: true, required: true)]
    public int $typeId;

    #[ApiProperty(required: true)]
    public ?string $typeName = null;

    #[ApiProperty(required: true)]
    public bool $isT2 = false;

    #[ApiProperty(required: true)]
    public int $runs = 1;

    #[ApiProperty(required: true)]
    public ?float $totalProductionCost = null;

    #[ApiProperty(required: true)]
    public ?float $sellPrice = null;

    #[ApiProperty(required: true)]
    public ?float $marginPercent = null;

    #[ApiProperty(required: true)]
    public ?int $sellStructureId = null;

    /** @var list<array{typeId: int, typeName: string|null, quantity: int, stage: string, buildCost: float|null, buildMaterials: list<array{typeId: int, typeName: string|null, quantity: int, unitPrice: float|null, totalPrice: float|null}>, buildJobInstallCost: float|null, buyCostJita: float|null, buyCostStructure: float|null, buyCostJitaCoveragePercent: float|null, verdict: string, savings: float|null, savingsPercent: float|null, meUsed: int, runs: int, missingData: list<array{reason: string, typeId: ?int}>, warnings: list<array{reason: string, typeId: int, coveragePercent: float}>, priceSources: array{build: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, buyJita: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, buyStructure: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null}}> */
    #[ApiProperty(required: true, schema: AnalysisSchema::BUY_VS_BUILD_COMPONENTS)]
    public array $components = [];

    #[ApiProperty(required: true)]
    public ?float $buildAllCost = null;

    #[ApiProperty(required: true)]
    public ?float $buyAllCost = null;

    #[ApiProperty(required: true)]
    public ?float $optimalMixCost = null;

    /** @var list<int> */
    #[ApiProperty(required: true)]
    public array $buildTypeIds = [];

    /** @var list<int> */
    #[ApiProperty(required: true)]
    public array $buyTypeIds = [];

    /** @var list<array{reason: string, typeId: ?int}> */
    #[ApiProperty(required: true)]
    public array $missingData = [];

    /** @var list<array{reason: string, typeId: int, coveragePercent: float}> */
    #[ApiProperty(required: true)]
    public array $warnings = [];

    /** @var array{materials: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, sale: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null}|array{} */
    #[ApiProperty(schema: PriceSourceSchema::MATERIALS_AND_SALE)]
    public array $priceSources = [];
}
