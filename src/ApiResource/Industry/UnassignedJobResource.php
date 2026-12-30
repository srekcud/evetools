<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Industry\Project\ProjectOperationSchema;
use App\ApiResource\Input\EmptyInput;
use App\State\Processor\Industry\DismissUnassignedJobProcessor;
use App\State\Provider\Industry\UnassignedJobsProvider;

#[ApiResource(
    shortName: 'UnassignedJob',
    description: 'ESI jobs of the user that no project clearly wins, with the lines they can be assigned to',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/unassigned-jobs',
            provider: UnassignedJobsProvider::class,
            paginationEnabled: false,
            openapi: new Model\Operation(summary: 'Unassigned jobs', description: 'Lists the jobs of the own characters that the matching pass did not link, with their valid candidate lines', tags: ['Industry - Projects']),
        ),
        new Post(
            uriTemplate: '/industry/unassigned-jobs/{esiJobId}/dismiss',
            uriVariables: [
                'esiJobId' => new Link(fromClass: self::class),
            ],
            processor: DismissUnassignedJobProcessor::class,
            input: EmptyInput::class,
            deserialize: false,
            output: false,
            status: 204,
            openapi: new Model\Operation(summary: 'Dismiss an unassigned job', description: 'Marks the job as not meant for a project: never proposed again, never linked automatically', tags: ['Industry - Projects']),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
class UnassignedJobResource
{
    #[ApiProperty(required: true, identifier: true)]
    public int $esiJobId;

    #[ApiProperty(required: true)]
    public string $characterName;

    #[ApiProperty(required: true)]
    public int $blueprintTypeId;

    #[ApiProperty(required: true)]
    public int $productTypeId;

    #[ApiProperty(required: true)]
    public ?string $productTypeName = null;

    #[ApiProperty(required: true)]
    public int $runs;

    #[ApiProperty(required: true)]
    public int $activityId;

    #[ApiProperty(required: true)]
    public ?int $stationId = null;

    #[ApiProperty(required: true)]
    public ?string $stationName = null;

    #[ApiProperty(required: true)]
    public string $startDate;

    #[ApiProperty(required: true)]
    public string $endDate;

    #[ApiProperty(required: true)]
    public string $status;

    /** @var list<array{projectId: string, projectName: string|null, lineId: string, lineName: string, remainingRuns: int, score: int, signals: list<string>, oversized: bool}> */
    #[ApiProperty(required: true, schema: ProjectOperationSchema::UNASSIGNED_JOB_CANDIDATES)]
    public array $candidates = [];
}
