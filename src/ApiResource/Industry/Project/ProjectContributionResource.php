<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Industry\PriceSourceSchema;
use App\ApiResource\Input\EmptyInput;
use App\ApiResource\Input\Industry\Project\AllocateUnclaimedStockInput;
use App\ApiResource\Input\Industry\Project\EditContributionInput;
use App\ApiResource\Input\Industry\Project\ReviewContributionInput;
use App\ApiResource\Input\Industry\Project\SubmitContributionInput;
use App\State\Processor\Industry\Project\AllocateUnclaimedStockProcessor;
use App\State\Processor\Industry\Project\EditContributionProcessor;
use App\State\Processor\Industry\Project\ReviewContributionProcessor;
use App\State\Processor\Industry\Project\SubmitContributionProcessor;
use App\State\Processor\Industry\Project\ValueContributionAtJitaPriceProcessor;
use App\State\Processor\Industry\Project\WithdrawContributionProcessor;
use App\State\Provider\Industry\Project\ProjectContributionCollectionProvider;
use App\State\Provider\Industry\Project\ProjectContributionItemProvider;

#[ApiResource(
    shortName: 'IndustryProjectContribution',
    description: 'Contributions to a group industry project',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/projects/{projectId}/contributions',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectContributionCollectionProvider::class,
            openapi: new Model\Operation(
                summary: 'List project contributions',
                description: 'Returns all contributions for the project',
                tags: ['Group Industry - Contributions'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/projects/{projectId}/contributions',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            processor: SubmitContributionProcessor::class,
            input: SubmitContributionInput::class,
            openapi: new Model\Operation(
                summary: 'Submit a contribution',
                description: 'Submits a new contribution (material, job install, BPC, or line rental)',
                tags: ['Group Industry - Contributions'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/projects/{projectId}/contributions/unclaimed-stock',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            processor: AllocateUnclaimedStockProcessor::class,
            input: AllocateUnclaimedStockInput::class,
            openapi: new Model\Operation(
                summary: 'Assign or donate unclaimed container stock',
                description: 'Records unclaimed container stock of a material line as an approved contribution: assigned to an accepted participant at the frozen launch price, or donated by the owner for no value (owner only)',
                tags: ['Group Industry - Contributions'],
            ),
        ),
        new Patch(
            uriTemplate: '/industry/projects/{projectId}/contributions/{id<[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}>}',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
                'id' => new Link(fromClass: self::class),
            ],
            provider: ProjectContributionItemProvider::class,
            processor: ReviewContributionProcessor::class,
            input: ReviewContributionInput::class,
            openapi: new Model\Operation(
                summary: 'Review a contribution',
                description: 'Approve or reject a pending contribution, or reopen an approved material contribution before the selling phase (admin/owner only)',
                tags: ['Group Industry - Contributions'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/projects/{projectId}/contributions/{id<[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}>}/value-at-jita-price',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
                'id' => new Link(fromClass: self::class),
            ],
            status: 200,
            processor: ValueContributionAtJitaPriceProcessor::class,
            input: EmptyInput::class,
            deserialize: false,
            openapi: new Model\Operation(
                summary: 'Value the units awaiting a wallet transaction at the Jita price',
                description: 'Switches a pending wallet purchase contribution to the Jita price of the deposit day for its units without a matching transaction (contributor only)',
                tags: ['Group Industry - Contributions'],
            ),
        ),
        new Patch(
            uriTemplate: '/industry/projects/{projectId}/contributions/{id<[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}>}/details',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
                'id' => new Link(fromClass: self::class),
            ],
            provider: ProjectContributionItemProvider::class,
            processor: EditContributionProcessor::class,
            input: EditContributionInput::class,
            openapi: new Model\Operation(
                summary: 'Edit your own pending contribution',
                description: 'Changes the quantity, note or entered value of a pending contribution (contributor only)',
                tags: ['Group Industry - Contributions'],
            ),
        ),
        new Delete(
            uriTemplate: '/industry/projects/{projectId}/contributions/{id<[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}>}',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
                'id' => new Link(fromClass: self::class),
            ],
            provider: ProjectContributionItemProvider::class,
            processor: WithdrawContributionProcessor::class,
            openapi: new Model\Operation(
                summary: 'Withdraw your own pending contribution',
                description: 'Removes a pending contribution (contributor only); the line reservation is kept',
                tags: ['Group Industry - Contributions'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
    normalizationContext: ['skip_null_values' => false],
)]
class ProjectContributionResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public ?string $memberCharacterName = null;

    #[ApiProperty(required: true)]
    public string $memberId;

    #[ApiProperty(required: true)]
    public ?string $bomItemId = null;

    #[ApiProperty(required: true)]
    public ?string $bomItemTypeName = null;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => ProjectLedgerSchema::CONTRIBUTION_TYPES])]
    public string $type;

    #[ApiProperty(required: true)]
    public int $quantity;

    #[ApiProperty(required: true)]
    public ?int $walletBackedQuantity = null;

    #[ApiProperty(required: true)]
    public ?float $estimatedValue;

    /** @var array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null */
    #[ApiProperty(required: true, schema: PriceSourceSchema::NULLABLE_SOURCE)]
    public ?array $estimatedValueSource = null;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => ProjectLedgerSchema::CONTRIBUTION_STATUSES])]
    public string $status;

    #[ApiProperty(required: true)]
    public bool $isAutoDetected;

    #[ApiProperty(required: true)]
    public bool $duplicatesDerived = false;

    #[ApiProperty(required: true)]
    public bool $isVerified;

    #[ApiProperty(required: true)]
    public bool $valuedAtJitaPrice = false;

    #[ApiProperty(required: true, schema: ProjectLedgerSchema::CONTRIBUTION_VALUE_SOURCE)]
    public ?string $valueSource = null;

    #[ApiProperty(required: true)]
    public int $awaitingQuantity = 0;

    #[ApiProperty(required: true)]
    public bool $switchableToJitaPrice = false;

    #[ApiProperty(required: true)]
    public bool $reopenable = false;

    #[ApiProperty(required: true)]
    public bool $editableByViewer = false;

    #[ApiProperty(required: true)]
    public bool $reviewableByViewer = false;

    #[ApiProperty(required: true)]
    public ?string $reviewedByCharacterName = null;

    #[ApiProperty(required: true)]
    public ?string $reviewedAt = null;

    #[ApiProperty(required: true)]
    public ?string $note = null;

    #[ApiProperty(required: true)]
    public string $createdAt;
}
