<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Assets\SyncStatusResource;
use App\ApiResource\Input\EmptyInput;
use App\State\Processor\Industry\RefreshBlueprintsProcessor;
use App\State\Provider\Industry\BlueprintLibraryProvider;

#[ApiResource(
    shortName: 'BlueprintLibrary',
    description: 'Blueprints owned by the user and by the corporation of the main character',
    operations: [
        new Get(
            uriTemplate: '/industry/blueprints',
            provider: BlueprintLibraryProvider::class,
            openapi: new Model\Operation(
                summary: 'Get the blueprint library',
                description: 'Returns one page of 100 blueprints of every character of the user and of the corporation of the main character that sit in a visible division, sorted by name, with the number of blueprints per kind before the kind filter',
                tags: ['Industry - Blueprints'],
                parameters: [
                    new Model\Parameter(name: 'page', in: 'query', required: false, schema: ['type' => 'integer', 'minimum' => 1, 'default' => 1]),
                    new Model\Parameter(name: 'scope', in: 'query', required: false, schema: ['type' => 'string', 'enum' => ['personal', 'corporation']]),
                    new Model\Parameter(name: 'kind[]', in: 'query', required: false, schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['bpo', 'bpc', 'bpr']]]),
                    new Model\Parameter(name: 'q', in: 'query', required: false, schema: ['type' => 'string', 'maxLength' => 100]),
                    new Model\Parameter(name: 'productTypeId[]', in: 'query', required: false, schema: ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'integer', 'minimum' => 1]]),
                    new Model\Parameter(name: 'usedByRunningJob', in: 'query', required: false, schema: ['type' => 'boolean']),
                ],
            ),
        ),
        new Post(
            uriTemplate: '/industry/blueprints/refresh',
            processor: RefreshBlueprintsProcessor::class,
            input: EmptyInput::class,
            deserialize: false,
            output: SyncStatusResource::class,
            openapi: new Model\Operation(
                summary: 'Refresh the blueprint library',
                description: 'Queues a sync of the blueprints of every character of the user and of their corporations',
                tags: ['Industry - Blueprints'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
    normalizationContext: ['skip_null_values' => false],
)]
class BlueprintLibraryResource
{
    #[ApiProperty(required: true, schema: BlueprintSchema::CORPORATION_STATE)]
    public string $corporationState;

    /** @var list<array{typeId: int, name: string, kind: string, me: int, te: int, runs: int|null, scope: string, ownerName: string|null, locationId: int, divisionNumber: int|null, divisionName: string|null, count: int, usedByRunningJob: bool, productTypeId: int|null, productName: string|null}> */
    #[ApiProperty(required: true, schema: BlueprintSchema::ENTRIES)]
    public array $blueprints = [];

    #[ApiProperty(required: true)]
    public int $total = 0;

    #[ApiProperty(required: true)]
    public int $page = 1;

    #[ApiProperty(required: true)]
    public int $pageCount = 1;

    #[ApiProperty(required: true)]
    public int $pageSize = 0;

    /** @var array{bpo: int, bpc: int, bpr: int} */
    #[ApiProperty(required: true, schema: BlueprintSchema::COUNT_BY_KIND)]
    public array $countByKind = ['bpo' => 0, 'bpc' => 0, 'bpr' => 0];
}
