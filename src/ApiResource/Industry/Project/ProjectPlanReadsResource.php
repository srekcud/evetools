<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Project\ProjectPlanReadsProvider;

#[ApiResource(
    shortName: 'ProjectPlanReads',
    description: 'Several reads of the plan of a project, answered together',
    operations: [
        new Get(
            uriTemplate: '/industry/projects/{projectId}/plan-reads',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectPlanReadsProvider::class,
            openapi: new Model\Operation(
                summary: 'Read several parts of the plan of the project at once',
                description: 'The parts query parameter (comma separated, all of them when absent) names workStations, sourcingDecisions, stationQuantities and transportLegs. Each part is the body of the endpoint of the same name, null when not asked. A work stations or sourcing decisions part that cannot be computed is null and explained in errors. Transport legs asked along with the station quantities of a project on a single station are null.',
                tags: ['Group Industry - Structures'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false, 'preserve_empty_objects' => true],
    security: "is_granted('ROLE_USER')",
)]
class ProjectPlanReadsResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    /**
     * @var array<string, mixed>|null
     */
    #[ApiProperty(required: true, schema: ProjectPlanSchema::WORK_STATIONS)]
    public ?array $workStations = null;

    /**
     * @var array<string, mixed>|null
     */
    #[ApiProperty(required: true, schema: ProjectPlanSchema::SOURCING_DECISIONS)]
    public ?array $sourcingDecisions = null;

    /**
     * @var list<array<string, mixed>>|null
     */
    #[ApiProperty(required: true, schema: ['type' => ['array', 'null'], 'items' => ProjectPlanSchema::STATION_QUANTITIES])]
    public ?array $stationQuantities = null;

    /**
     * @var array<string, mixed>|null
     */
    #[ApiProperty(required: true, schema: ProjectPlanSchema::TRANSPORT_LEGS)]
    public ?array $transportLegs = null;

    /**
     * @var \ArrayObject<string, string>
     */
    #[ApiProperty(required: true, schema: ProjectPlanSchema::PLAN_READ_ERRORS)]
    public \ArrayObject $errors;
}
