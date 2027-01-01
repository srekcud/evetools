<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\StockpileStatusProvider;

#[ApiResource(
    shortName: 'StockpileStatus',
    description: 'Stockpile dashboard status with KPIs',
    operations: [
        new Get(
            uriTemplate: '/industry/stockpile-status',
            provider: StockpileStatusProvider::class,
            openapi: new Model\Operation(summary: 'Get stockpile status', description: 'Returns stockpile status with inventory comparison and KPIs', tags: ['Industry - Stockpile']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class StockpileStatusResource
{
    #[ApiProperty(required: true)]
    public int $targetCount = 0;

    #[ApiProperty(required: true, schema: ['type' => ['string', 'null'], 'enum' => ['ok', 'stale', 'never_synced', null]])]
    public ?string $assetsReadState = null;

    #[ApiProperty(required: true)]
    public int $assetsStaleAfterHours;

    /** @var array<string, array{items: list<array{id: string, typeId: int, typeName: string, targetQuantity: int, remainingTargetQuantity: int, stock: int, percent: float, status: string, unitPrice: float|null, stockValue: float|null, deficit: int, deficitCost: float|null, stage: string, sourceProductTypeId: int|null, inProduction: int, onSale: int, locations: list<array{locationId: int, locationName: string, systemName: string|null, quantity: int}>, suggestedProjectRuns: int|null, priceSources: array{stock: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null, deficit: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null}}>, totalValue: float|null, healthPercent: float}> */
    #[ApiProperty(required: true, schema: StockpileSchema::STAGES_BY_NAME)]
    public array $stages = [];

    /** @var array{pipelineHealth: float, totalInvested: float|null, bottleneck: array<string, mixed>|null, estOutput: array{ready: int, total: int, readyNames: list<string>}}|array{} */
    #[ApiProperty(required: true, schema: StockpileSchema::KPIS)]
    public array $kpis = [];

    /** @var list<array<string, mixed>> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => StockpileSchema::ITEM])]
    public array $shoppingList = [];

    /** @var list<int> */
    #[ApiProperty(required: true)]
    public array $importsWithoutPlan = [];

    /** @var list<array{typeId: int, reason: string}> */
    #[ApiProperty(required: true)]
    public array $failedProducts = [];

    /** @var list<int> */
    #[ApiProperty(required: true)]
    public array $missingPriceTypeIds = [];

    /** @var array{stockValue: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null, deficitCost: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null}|array{} */
    #[ApiProperty(schema: PriceSourceSchema::STOCKPILE_STATUS)]
    public array $priceSources = [];

    /** @var array{runningJobs: bool, sellOrders: bool, charactersToReconnect: list<string>, jobsWithUnknownOutput: int} */
    #[ApiProperty(required: true, schema: StockpileSchema::INCOMING_SOURCES)]
    public array $incomingSources = ['runningJobs' => false, 'sellOrders' => false, 'charactersToReconnect' => [], 'jobsWithUnknownOutput' => 0];
}
