<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Project\ProjectCockpitProvider;

#[ApiResource(
    shortName: 'ProjectCockpit',
    description: 'Delivery counters, price alert and undercut sell orders of an industry project',
    operations: [
        new Get(
            uriTemplate: '/industry/projects/{projectId}/cockpit',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectCockpitProvider::class,
            openapi: new Model\Operation(
                summary: 'Get project cockpit',
                description: 'Returns the purchases still to deliver, the price alert and the undercut sell orders of the connected pilot',
                tags: ['Group Industry - Cockpit'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProjectCockpitResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $projectId;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => ProjectSchema::STATUSES])]
    public string $status;

    #[ApiProperty(required: true)]
    public int $purchasesToDeliverCount;

    #[ApiProperty(required: true)]
    public int $purchasesToDeliverUnknownCount;

    /**
     * @var array{
     *     typeId: int,
     *     typeName: string,
     *     quantity: int,
     *     jitaUnitPrice: float,
     *     breakEvenPerUnit: float,
     *     gapPerUnit: float,
     * }|null
     */
    #[ApiProperty(required: true, schema: ProjectViewSchema::PRICE_ALERT)]
    public ?array $priceAlert = null;

    /**
     * @var list<array<string, mixed>>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectSchema::SELL_ORDER])]
    public array $undercutOrders = [];
}
