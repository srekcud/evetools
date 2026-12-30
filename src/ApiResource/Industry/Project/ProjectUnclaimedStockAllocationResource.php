<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\Project\AllocateAllUnclaimedStockInput;
use App\State\Processor\Industry\Project\AllocateAllUnclaimedStockProcessor;

#[ApiResource(
    shortName: 'IndustryProjectUnclaimedStockAllocation',
    description: 'Allocation of all the unclaimed container stock of a group industry project',
    operations: [
        new Post(
            uriTemplate: '/industry/projects/{projectId}/unclaimed-stock/allocations',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            status: 200,
            processor: AllocateAllUnclaimedStockProcessor::class,
            input: AllocateAllUnclaimedStockInput::class,
            openapi: new Model\Operation(
                summary: 'Assign or donate all the unclaimed container stock',
                description: 'Records the whole unclaimed stock of every line as approved contributions in one transaction: assigned to an accepted participant at the frozen launch price of each line (a line without launch price is skipped), or donated by the owner for no value. All or nothing (owner only)',
                tags: ['Group Industry - Contributions'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
class ProjectUnclaimedStockAllocationResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $projectId;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => ProjectLedgerSchema::UNCLAIMED_STOCK_MODES])]
    public string $mode;

    /**
     * @var list<array{bomItemId: string, typeName: string, quantity: int}>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectLedgerSchema::ALLOCATION_LINE])]
    public array $allocated = [];

    /**
     * @var list<array{bomItemId: string, typeName: string, quantity: int}>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectLedgerSchema::ALLOCATION_LINE])]
    public array $skipped = [];
}
