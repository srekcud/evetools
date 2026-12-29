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
)]
class IndustryProjectResource
{
    #[ApiProperty(identifier: true)]
    public string $id;

    public ?string $name = null;

    public string $status;

    public string $planStatus;

    #[Context([AbstractObjectNormalizer::SKIP_NULL_VALUES => false])]
    public ?string $planError = null;

    public string $shortLinkCode;

    /** @var list<string> */
    public array $containerNames = [];

    public bool $private = true;

    public bool $personalUse = false;

    public bool $solo = false;

    public bool $acceptsOutsideFavoriteSystem = false;

    public bool $excludesInvention = false;

    /** @var array<string, array{structureId: string, recommendedStructureId: string|null}> */
    public array $workStations = [];

    /** @var list<int>|null */
    public ?array $producerCharacterIds = null;

    public float $minimumOutsideSaving;

    public ?string $notes = null;

    public ?int $sellStructureId = null;

    public ?string $sellStructureName = null;

    public string $ownerCharacterName;

    public ?int $ownerCorporationId = null;

    public int $membersCount = 0;

    public int $contributionsCount = 0;

    /** @var list<array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int}> */
    public array $items = [];

    public ?float $totalBomValue = null;

    public float $fulfillmentPercent = 0.0;

    public ?float $approvedContributionValue = 0.0;

    public ?int $pendingContributionCount = null;

    public ?float $brokerFeePercent = null;

    public ?float $salesTaxPercent = null;

    /** @var array<string, int|float>|null */
    public ?array $lineRentalRatesOverride = null;

    /** @var int[] */
    public array $blacklistGroupIds = [];

    /** @var int[] */
    public array $blacklistTypeIds = [];

    public string $createdAt;

    /** Current user's role in the project, null if not a member */
    public ?string $myRole = null;

    /** Current user's membership status (accepted/pending), null if not a member */
    public ?string $myStatus = null;
}
