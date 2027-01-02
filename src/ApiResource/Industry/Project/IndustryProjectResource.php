<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\EmptyInput;
use App\ApiResource\Input\Industry\Project\CreateProjectInput;
use App\ApiResource\Input\Industry\Project\UpdateProjectInput;
use App\State\Processor\Industry\Project\CreateProjectProcessor;
use App\State\Processor\Industry\Project\DeleteProjectProcessor;
use App\State\Processor\Industry\Project\JoinProjectProcessor;
use App\State\Processor\Industry\Project\UpdateProjectProcessor;
use App\State\Provider\Industry\Project\AvailableProjectsProvider;
use App\State\Provider\Industry\Project\ProjectCollectionProvider;
use App\State\Provider\Industry\Project\ProjectDeleteProvider;
use App\State\Provider\Industry\Project\ProjectProvider;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;

#[ApiResource(
    shortName: 'IndustryProject',
    description: 'Group industry collaborative projects',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/projects',
            provider: ProjectCollectionProvider::class,
            openapi: new Model\Operation(
                summary: 'List my projects',
                description: 'Returns all group industry projects where the current user is a member',
                tags: ['Group Industry - Projects'],
            ),
        ),
        new GetCollection(
            uriTemplate: '/industry/projects/available',
            provider: AvailableProjectsProvider::class,
            openapi: new Model\Operation(
                summary: 'List available projects',
                description: 'Returns same-corp projects the user has not yet joined',
                tags: ['Group Industry - Projects'],
            ),
        ),
        new Get(
            uriTemplate: '/industry/projects/{id<[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}>}',
            provider: ProjectProvider::class,
            openapi: new Model\Operation(
                summary: 'Get project details',
                description: 'Returns detailed project information with items, BOM summary, and current user role',
                tags: ['Group Industry - Projects'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/projects',
            processor: CreateProjectProcessor::class,
            input: CreateProjectInput::class,
            openapi: new Model\Operation(
                summary: 'Create a project',
                description: 'Creates a new group industry project with BOM generation',
                tags: ['Group Industry - Projects'],
            ),
        ),
        new Patch(
            uriTemplate: '/industry/projects/{id<[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}>}',
            provider: ProjectProvider::class,
            processor: UpdateProjectProcessor::class,
            input: UpdateProjectInput::class,
            openapi: new Model\Operation(
                summary: 'Update a project',
                description: 'Updates project settings or transitions status (owner/admin only)',
                tags: ['Group Industry - Projects'],
            ),
        ),
        new Delete(
            uriTemplate: '/industry/projects/{id<[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}>}',
            provider: ProjectDeleteProvider::class,
            processor: DeleteProjectProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete a project',
                description: 'Deletes a group industry project (owner only)',
                tags: ['Group Industry - Projects'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/projects/join/{shortLinkCode}',
            uriVariables: [
                'shortLinkCode' => new Link(
                    fromClass: self::class,
                    identifiers: ['shortLinkCode'],
                ),
            ],
            processor: JoinProjectProcessor::class,
            input: EmptyInput::class,
            deserialize: false,
            openapi: new Model\Operation(
                summary: 'Join a project via short link',
                description: 'Join a group industry project using its short link code. Same-corp members are auto-accepted.',
                tags: ['Group Industry - Projects'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
    normalizationContext: ['skip_null_values' => false],
)]
class IndustryProjectResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public ?string $name = null;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => ProjectSchema::STATUSES])]
    public string $status;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => ProjectLedgerSchema::PLAN_STATUSES])]
    public string $planStatus;

    #[Context([AbstractObjectNormalizer::SKIP_NULL_VALUES => false])]
    #[ApiProperty(required: true)]
    public ?string $planError = null;

    #[ApiProperty(required: true)]
    public string $shortLinkCode;

    /** @var list<string> */
    #[ApiProperty(required: true, schema: ProjectLedgerSchema::STRINGS)]
    public array $containerNames = [];

    #[ApiProperty(required: true)]
    public bool $private = true;

    #[ApiProperty(required: true)]
    public bool $personalUse = false;

    #[ApiProperty(required: true)]
    public bool $solo = false;

    #[ApiProperty(required: true)]
    public bool $acceptsOutsideFavoriteSystem = false;

    #[ApiProperty(required: true)]
    public bool $excludesInvention = false;

    /** @var array<string, array{structureId: string, recommendedStructureId: string|null}> */
    #[ApiProperty(required: true, schema: ProjectLedgerSchema::WORK_STATIONS)]
    public array $workStations = [];

    /** @var list<int>|null */
    #[ApiProperty(required: true, schema: ProjectLedgerSchema::PRODUCER_CHARACTER_IDS)]
    public ?array $producerCharacterIds = null;

    #[ApiProperty(required: true)]
    public float $minimumOutsideSaving;

    #[ApiProperty(required: true)]
    public ?float $maxJobDurationDays = null;

    #[ApiProperty(required: true)]
    public ?int $rawMaterialSafetyMarginPercent = null;

    #[ApiProperty(required: true)]
    public ?int $effectiveRawMaterialSafetyMarginPercent = null;

    #[ApiProperty(required: true)]
    public bool $fixedRuns = false;

    #[ApiProperty(required: true)]
    public ?string $notes = null;

    #[ApiProperty(required: true)]
    public ?int $sellStructureId = null;

    #[ApiProperty(required: true)]
    public ?string $sellStructureName = null;

    #[ApiProperty(required: true)]
    public string $ownerCharacterName;

    #[ApiProperty(required: true)]
    public ?int $ownerCorporationId = null;

    #[ApiProperty(required: true)]
    public int $membersCount = 0;

    #[ApiProperty(required: true)]
    public int $contributionsCount = 0;

    /** @var list<array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int}> */
    #[ApiProperty(required: true, schema: ProjectLedgerSchema::ITEMS)]
    public array $items = [];

    #[ApiProperty(required: true)]
    public ?float $totalBomValue = null;

    #[ApiProperty(required: true)]
    public float $fulfillmentPercent = 0.0;

    #[ApiProperty(required: true)]
    public ?float $approvedContributionValue = 0.0;

    #[ApiProperty(required: true)]
    public ?int $pendingContributionCount = null;

    #[ApiProperty(required: true)]
    public ?float $brokerFeePercent = null;

    #[ApiProperty(required: true)]
    public ?float $salesTaxPercent = null;

    /** @var array<string, int|float>|null */
    #[ApiProperty(required: true, schema: ProjectLedgerSchema::LINE_RENTAL_RATES)]
    public ?array $lineRentalRatesOverride = null;

    /** @var int[] */
    #[ApiProperty(required: true, schema: ProjectLedgerSchema::INTEGERS)]
    public array $blacklistGroupIds = [];

    /** @var int[] */
    #[ApiProperty(required: true, schema: ProjectLedgerSchema::INTEGERS)]
    public array $blacklistTypeIds = [];

    #[ApiProperty(required: true)]
    public string $createdAt;

    /** Current user's role in the project, null if not a member */
    #[ApiProperty(required: true, schema: ProjectLedgerSchema::VIEWER_ROLE)]
    public ?string $myRole = null;

    /** Current user's membership status (accepted/pending), null if not a member */
    #[ApiProperty(required: true, schema: ProjectLedgerSchema::VIEWER_STATUS)]
    public ?string $myStatus = null;
}
