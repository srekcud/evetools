<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Project\ProjectSourcingDecisionsProvider;

#[ApiResource(
    shortName: 'ProjectSourcingDecisions',
    description: 'Bottom-up buy or build decision of every intermediate of a project, at the cost delivered to the station that consumes it',
    operations: [
        new Get(
            uriTemplate: '/industry/projects/{projectId}/sourcing-decisions',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectSourcingDecisionsProvider::class,
            openapi: new Model\Operation(
                summary: 'Decide buy or build for each intermediate of the project, from the base materials up',
                description: 'Returns one row per base material and per intermediate with the build, Jita plus import and capital market options at their delivered cost, the recommended and the chosen option, and the totals of the recalculated plan. The optional buy and build query parameters (comma separated type ids) replace the stored choices for this reading only. The optional slotHourValue query parameter (ISK per slot hour, or realized for the reader\'s own ISK per hour of the last 30 days) adds the value of the slot hours of a build to its cost in the comparison; it is off by default and changes no plan.',
                tags: ['Group Industry - Sourcing decisions'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProjectSourcingDecisionsResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    /**
     * @var list<array<string, mixed>>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectPlanSchema::SOURCING_DECISION_ROW])]
    public array $rows = [];

    /**
     * @var array<string, mixed>
     */
    #[ApiProperty(required: true, schema: ProjectPlanSchema::SOURCING_DECISION_TOTALS)]
    public array $totals = [];

    /**
     * @var list<int>
     */
    #[ApiProperty(required: true)]
    public array $boughtTypeIds = [];

    #[ApiProperty(required: true, schema: ['type' => ['number', 'null']])]
    public ?float $slotHourValue = null;

    #[ApiProperty(required: true, schema: ['type' => ['string', 'null'], 'enum' => ['isk_per_hour_unknown', 'isk_per_hour_not_positive', null]])]
    public ?string $slotHourUnavailableReason = null;
}
