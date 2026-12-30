<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Project\ProjectWorkStationsProvider;

#[ApiResource(
    shortName: 'ProjectWorkStations',
    description: 'Station comparison for each type of work of the plan of the project',
    operations: [
        new Get(
            uriTemplate: '/industry/projects/{projectId}/work-stations',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectWorkStationsProvider::class,
            openapi: new Model\Operation(
                summary: 'Compare the stations of the project for each type of work',
                description: 'Returns one entry per type of work of the plan, with the travels and the total cost of each candidate structure',
                tags: ['Group Industry - Structures'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProjectWorkStationsResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id = '';

    #[ApiProperty(required: true)]
    public ?int $courierHubSolarSystemId = null;

    #[ApiProperty(required: true)]
    public ?string $courierHubSolarSystemName = null;

    #[ApiProperty(required: true)]
    public ?float $courierIskPerCubicMeter = null;

    #[ApiProperty(required: true)]
    public ?float $jumpBridgeIskPerCubicMeter = null;

    /**
     * @var list<array<string, mixed>>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectPlanSchema::WORK_STATION_TYPE])]
    public array $workTypes = [];

    /**
     * @var list<array{id: string, name: string, structureType: string}>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectPlanSchema::STRUCTURE_TO_SPECIFY])]
    public array $structuresToSpecify = [];
}
