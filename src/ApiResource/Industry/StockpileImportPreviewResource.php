<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\StockpileImportInput;
use App\ApiResource\Input\Industry\StockpileItemsImportInput;
use App\State\Processor\Industry\StockpileImportPreviewProcessor;
use App\State\Processor\Industry\StockpileItemsImportPreviewProcessor;

#[ApiResource(
    shortName: 'StockpileImportPreview',
    description: 'Preview stockpile import from a blueprint',
    operations: [
        new Post(
            uriTemplate: '/industry/stockpile-targets/preview',
            processor: StockpileImportPreviewProcessor::class,
            input: StockpileImportInput::class,
            openapi: new Model\Operation(summary: 'Preview import', description: 'Preview targets that would be imported from a blueprint', tags: ['Industry - Stockpile']),
        ),
        new Post(
            uriTemplate: '/industry/stockpile-targets/items/preview',
            processor: StockpileItemsImportPreviewProcessor::class,
            input: StockpileItemsImportInput::class,
            openapi: new Model\Operation(summary: 'Preview items import', description: 'Preview targets that would be imported from an EFT fit, a multibuy list or a saved doctrine, times a multiplier', tags: ['Industry - Stockpile']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class StockpileImportPreviewResource
{
    /** @var array<string, list<array{typeId: int, typeName: string, quantity: int, unitPrice: float|null, priceSource: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null}>> */
    #[ApiProperty(required: true, schema: StockpileSchema::IMPORT_STAGES)]
    public array $stages = [];

    #[ApiProperty(required: true)]
    public int $totalItems = 0;

    #[ApiProperty(required: true)]
    public ?float $estimatedCost = null;

    /** @var list<int> */
    #[ApiProperty(required: true)]
    public array $missingPriceTypeIds = [];

    /** @var array{estimatedCost: array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null}|array{} */
    #[ApiProperty(schema: PriceSourceSchema::STOCKPILE_IMPORT)]
    public array $priceSources = [];

    /** @var list<string> */
    #[ApiProperty(required: true)]
    public array $unresolvedNames = [];
}
