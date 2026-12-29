<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\BatchScanProvider;

#[ApiResource(
    shortName: 'IndustryBatchScan',
    description: 'Batch profit scan for all manufacturable products',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/profit-scan',
            provider: BatchScanProvider::class,
            openapi: new Model\Operation(
                summary: 'Scan profit margins',
                description: 'Scans all manufacturable/reactable products and returns ranked profit data',
                tags: ['Industry - Scanner'],
                parameters: [
                    new Model\Parameter(name: 'category', in: 'query', required: false, schema: ['type' => 'string', 'default' => 'all']),
                    new Model\Parameter(name: 'minMargin', in: 'query', required: false, schema: ['type' => 'number']),
                    new Model\Parameter(name: 'minDailyVolume', in: 'query', required: false, schema: ['type' => 'number']),
                    new Model\Parameter(name: 'sellVenue', in: 'query', required: false, schema: ['type' => 'string', 'default' => 'jita']),
                    new Model\Parameter(name: 'structureId', in: 'query', required: false, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'solarSystemId', in: 'query', required: false, schema: ['type' => 'integer']),
                ],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class BatchScanResultResource
{
    #[ApiProperty(required: true)]
    public int $typeId;

    #[ApiProperty(required: true)]
    public ?string $typeName = null;

    #[ApiProperty(required: true)]
    public string $groupName = '';

    /** "T1", "T2", "Capital", "Reaction" */
    #[ApiProperty(required: true)]
    public string $categoryLabel = '';

    #[ApiProperty(required: true)]
    public ?float $marginPercent = null;

    #[ApiProperty(required: true)]
    public ?float $profitPerUnit = null;

    #[ApiProperty(required: true)]
    public ?float $dailyVolume = null;

    #[ApiProperty(required: true)]
    public ?float $iskPerDay = null;

    #[ApiProperty(required: true)]
    public ?float $materialCost = null;

    #[ApiProperty(required: true)]
    public ?float $importCost = null;

    #[ApiProperty(required: true)]
    public ?float $exportCost = null;

    #[ApiProperty(required: true)]
    public ?float $sellPrice = null;

    #[ApiProperty(required: true)]
    public int $meUsed = 0;

    #[ApiProperty(required: true)]
    public int $teUsed = 0;

    /** "manufacturing" or "reaction" */
    #[ApiProperty(required: true)]
    public string $activityType = 'manufacturing';

    /** Whether this item's blueprint is a faction BPC (expensive, not inventable) */
    #[ApiProperty(required: true)]
    public bool $isFactionBlueprint = false;

    /** User-defined BPC cost per run, null if not set */
    #[ApiProperty(required: true)]
    public ?float $bpcCostPerRun = null;

    /** Whether at least one character has all required skills */
    #[ApiProperty(required: true)]
    public bool $hasAllSkills = true;

    /** Number of missing skills (best character) */
    #[ApiProperty(required: true)]
    public int $missingSkillCount = 0;

    /** Number of required skills whose level is unknown on the best character (skills never synchronised) */
    #[ApiProperty(required: true)]
    public int $unknownSkillCount = 0;

    /** Why the margins are unknown ("missing_sale_price", "missing_material_price" or "missing_volume"), null when they are known */
    #[ApiProperty(required: true)]
    public ?string $unknownReason = null;
    #[ApiProperty(required: true)]
    public ?string $unknownReasonStructureId = null;

    /** @var list<int> Material typeIds without a Jita price */
    #[ApiProperty(required: true)]
    public array $missingPriceTypeIds = [];

    /** @var array{estimatedSales: int, sellThroughRate: ?float, medianDaysToSell: ?float, confidence: string}|null Contract sales of the last 30 days, only on the contracts venue and for a type with a closed contract; "low" or "medium" confidence */
    #[ApiProperty(required: true, schema: [
        'type' => ['object', 'null'],
        'required' => ['estimatedSales', 'sellThroughRate', 'medianDaysToSell', 'confidence'],
        'properties' => [
            'estimatedSales' => ['type' => 'integer'],
            'sellThroughRate' => ['type' => ['number', 'null']],
            'medianDaysToSell' => ['type' => ['number', 'null']],
            'confidence' => ['type' => 'string', 'enum' => ['low', 'medium']],
        ],
    ])]
    public ?array $contractSales = null;

    /** @var array{materials: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, sale: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}, assumptions: array{runs: int, materialEfficiency: int}}|array{} */
    #[ApiProperty(schema: PriceSourceSchema::MATERIALS_AND_SALE)]
    public array $priceSources = [];
}
