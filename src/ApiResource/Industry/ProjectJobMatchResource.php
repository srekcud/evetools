<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Industry\Project\ProjectBomLineResource;
use App\ApiResource\Industry\Project\IndustryProjectResource;
use App\ApiResource\Industry\Project\ProjectViewSchema;
use App\ApiResource\Input\Industry\AssignUnassignedJobInput;
use App\ApiResource\Input\Industry\LinkJobInput;
use App\Entity\IndustryProjectJobMatch;
use App\State\Processor\Industry\AssignUnassignedJobProcessor;
use App\State\Processor\Industry\LinkJobProcessor;
use App\State\Processor\Industry\UnlinkJobProcessor;
use App\State\Provider\Industry\JobMatchDeleteProvider;

#[ApiResource(
    shortName: 'ProjectJobMatch',
    description: 'ESI job linked to a job line of the project BOM',
    operations: [
        new Post(
            uriTemplate: '/industry/projects/{projectId}/bom/{lineId}/link-job',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
                'lineId' => new Link(fromClass: ProjectBomLineResource::class),
            ],
            processor: LinkJobProcessor::class,
            input: LinkJobInput::class,
            openapi: new Model\Operation(summary: 'Link ESI job', description: 'Links an ESI job of the owner to a job line of the BOM', tags: ['Industry - Projects']),
        ),
        new Post(
            uriTemplate: '/industry/unassigned-jobs/{esiJobId}/assign',
            uriVariables: [
                'esiJobId' => new Link(fromClass: UnassignedJobResource::class),
            ],
            processor: AssignUnassignedJobProcessor::class,
            input: AssignUnassignedJobInput::class,
            openapi: new Model\Operation(summary: 'Assign an unassigned job', description: 'Links an unassigned job of the user to one of its valid candidate lines', tags: ['Industry - Projects']),
        ),
        new Delete(
            uriTemplate: '/industry/projects/{projectId}/job-matches/{id}',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
                'id' => new Link(fromClass: self::class),
            ],
            provider: JobMatchDeleteProvider::class,
            processor: UnlinkJobProcessor::class,
            openapi: new Model\Operation(summary: 'Unlink ESI job', description: 'Removes a job link from a BOM line', tags: ['Industry - Projects']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProjectJobMatchResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public string $bomLineId;

    #[ApiProperty(required: true)]
    public int $esiJobId;

    #[ApiProperty(required: true)]
    public ?float $cost = null;

    #[ApiProperty(required: true)]
    public string $status;

    #[ApiProperty(required: true)]
    public ?string $startDate = null;

    #[ApiProperty(required: true)]
    public ?string $endDate = null;

    #[ApiProperty(required: true)]
    public int $runs;

    #[ApiProperty(required: true)]
    public ?int $successfulRuns = null;

    #[ApiProperty(required: true)]
    public ?string $characterName = null;

    #[ApiProperty(required: true)]
    public string $matchedAt;

    #[ApiProperty(required: true)]
    public ?int $facilityId = null;

    #[ApiProperty(required: true)]
    public ?string $facilityName = null;

    #[ApiProperty(required: true)]
    public bool $manual;

    /** @var list<string>|null */
    #[ApiProperty(required: true, schema: ['type' => ['array', 'null'], 'items' => ['type' => 'string']])]
    public ?array $matchSignals = null;

    /** @var array{blueprint: array<string, mixed>, output: array<string, mixed>}|null */
    #[ApiProperty(required: true, schema: ProjectViewSchema::JOB_LOCATIONS)]
    public ?array $locations = null;

    public static function fromEntity(IndustryProjectJobMatch $match): self
    {
        $resource = new self();
        $resource->id = (string) $match->getId();
        $resource->bomLineId = $match->getBomLine()->getId()->toRfc4122();
        $resource->esiJobId = $match->getEsiJobId();
        $resource->cost = $match->getCost();
        $resource->status = $match->getStatus();
        $resource->startDate = $match->getStartDate()?->format('c');
        $resource->endDate = $match->getEndDate()?->format('c');
        $resource->runs = $match->getRuns();
        $resource->successfulRuns = $match->getSuccessfulRuns();
        $resource->characterName = $match->getCharacterName();
        $resource->matchedAt = $match->getMatchedAt()->format('c');
        $resource->facilityId = $match->getFacilityId();
        $resource->facilityName = $match->getFacilityName();
        $resource->manual = $match->isManual();
        $resource->matchSignals = $match->getMatchSignals();

        return $resource;
    }
}
