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
    description: 'Phases and next action of an industry project',
    operations: [
        new Get(
            uriTemplate: '/industry/projects/{projectId}/cockpit',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectCockpitProvider::class,
            openapi: new Model\Operation(
                summary: 'Get project cockpit',
                description: 'Returns the five phases of the project and the next action of the connected pilot',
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

    /**
     * @var list<array{
     *     key: string,
     *     state: string,
     *     counter: array{done: int, total: int},
     *     blockedReason: array{code: string, count: int}|null,
     * }>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectSchema::PHASE])]
    public array $phases;

    /**
     * @var array{
     *     code: string,
     *     blocked: bool,
     *     tab: string|null,
     *     targetStatus: string|null,
     *     bomLineId: string|null,
     *     typeId: int|null,
     *     typeName: string|null,
     *     quantity: int|null,
     *     endsAt: string|null,
     *     jobs: list<array{characterName: string|null, runs: int, count: int}>,
     * }
     */
    #[ApiProperty(required: true, schema: ProjectViewSchema::NEXT_ACTION)]
    public array $nextAction;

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
