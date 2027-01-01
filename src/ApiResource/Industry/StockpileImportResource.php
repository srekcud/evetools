<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\StockpileImportInput;
use App\ApiResource\Input\Industry\StockpileItemsImportInput;
use App\State\Processor\Industry\StockpileImportProcessor;
use App\State\Processor\Industry\StockpileItemsImportProcessor;

#[ApiResource(
    shortName: 'StockpileImport',
    description: 'Import stockpile targets from a blueprint',
    operations: [
        new Post(
            uriTemplate: '/industry/stockpile-targets/import',
            processor: StockpileImportProcessor::class,
            input: StockpileImportInput::class,
            openapi: new Model\Operation(summary: 'Import targets', description: 'Import stockpile targets from a blueprint production tree', tags: ['Industry - Stockpile']),
        ),
        new Post(
            uriTemplate: '/industry/stockpile-targets/items/import',
            processor: StockpileItemsImportProcessor::class,
            input: StockpileItemsImportInput::class,
            openapi: new Model\Operation(summary: 'Import items as targets', description: 'Import an EFT fit, a multibuy list or a saved doctrine, times a multiplier, as final product stockpile targets', tags: ['Industry - Stockpile']),
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
class StockpileImportResource
{
    public string $status = 'success';

    public int $importedCount = 0;

    /** @var list<string> */
    #[ApiProperty(required: true)]
    public array $unresolvedNames = [];
}
