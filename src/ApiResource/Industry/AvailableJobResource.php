<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Industry\Project\IndustryProjectResource;
use App\ApiResource\Industry\Project\ProjectOperationSchema;
use App\State\Provider\Industry\AvailableJobsProvider;

#[ApiResource(
    shortName: 'AvailableJob',
    description: 'ESI jobs available for linking to the job lines of the project BOM',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/projects/{projectId}/available-jobs',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: AvailableJobsProvider::class,
            openapi: new Model\Operation(summary: 'Available ESI jobs', description: 'Lists ESI jobs on the blueprints of the job lines, with link status: the jobs of every accepted participant for the owner, the own jobs of the user for any other accepted participant', tags: ['Industry - Projects']),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
class AvailableJobResource
{
    #[ApiProperty(required: true)]
    public int $esiJobId;

    #[ApiProperty(required: true)]
    public int $blueprintTypeId;

    #[ApiProperty(required: true)]
    public int $productTypeId;

    #[ApiProperty(required: true)]
    public ?string $productTypeName;

    #[ApiProperty(required: true)]
    public int $runs;

    #[ApiProperty(required: true)]
    public ?float $cost;

    #[ApiProperty(required: true)]
    public string $status;

    #[ApiProperty(required: true)]
    public string $startDate;

    #[ApiProperty(required: true)]
    public string $endDate;

    #[ApiProperty(required: true)]
    public string $characterName;

    #[ApiProperty(required: true)]
    public ?string $linkedToBomLineId = null;

    #[ApiProperty(required: true)]
    public ?string $linkedToBomLineName = null;

    #[ApiProperty(required: true)]
    public ?string $matchId = null;

    #[ApiProperty(required: true)]
    public int $linkedRuns = 0;

    #[ApiProperty(required: true)]
    public int $remainingRuns = 0;

    /** @var list<string> */
    #[ApiProperty(required: true, schema: ProjectOperationSchema::STRINGS)]
    public array $linkableBomLineIds = [];

    #[ApiProperty(required: true)]
    public bool $linkedToAnotherProject = false;
}
