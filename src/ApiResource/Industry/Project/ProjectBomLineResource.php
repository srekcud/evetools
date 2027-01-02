<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Industry\PriceSourceSchema;
use App\State\Provider\Industry\Project\ProjectBomProvider;

#[ApiResource(
    shortName: 'ProjectBomLine',
    description: 'Bill of Materials for a group industry project',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/projects/{projectId}/bom',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectBomProvider::class,
            openapi: new Model\Operation(
                summary: 'Get project BOM',
                description: 'Returns the full Bill of Materials (materials + jobs) for the project',
                tags: ['Group Industry - BOM'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class ProjectBomLineResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public int $typeId;

    #[ApiProperty(required: true)]
    public string $typeName;

    #[ApiProperty(required: true)]
    public int $requiredQuantity;

    #[ApiProperty(required: true)]
    public int $fulfilledQuantity;

    #[ApiProperty(required: true)]
    public int $remainingQuantity;

    #[ApiProperty(required: true)]
    public int $safetyMarginQuantity = 0;

    #[ApiProperty(required: true)]
    public float $fulfillmentPercent;

    #[ApiProperty(required: true)]
    public ?int $containerQuantity = null;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => ProjectPlanSchema::CONTAINER_STOCK_STATES])]
    public string $containerStockState = 'none';

    #[ApiProperty(required: true)]
    public ?float $estimatedPrice = null;

    #[ApiProperty(required: true)]
    public ?float $launchPrice = null;

    #[ApiProperty(required: true)]
    public ?int $unclaimedQuantity = null;

    #[ApiProperty(required: true)]
    public ?float $unclaimedValue = null;

    #[ApiProperty(required: true)]
    public ?float $estimatedTotal = null;

    /** @var array{market: string, side: string, method: string, coveragePercent: ?float, percentile?: float}|null */
    #[ApiProperty(required: true, schema: PriceSourceSchema::NULLABLE_SOURCE)]
    public ?array $estimatedPriceSource = null;

    #[ApiProperty(required: true)]
    public bool $isJob;

    #[ApiProperty(required: true, schema: ['type' => ['string', 'null'], 'enum' => [...ProjectPlanSchema::JOB_GROUPS, null]])]
    public ?string $jobGroup = null;

    #[ApiProperty(required: true)]
    public ?string $activityType = null;

    #[ApiProperty(required: true)]
    public ?string $blueprintName = null;

    #[ApiProperty(required: true)]
    public ?int $parentTypeId = null;

    #[ApiProperty(required: true)]
    public ?int $meLevel = null;

    #[ApiProperty(required: true)]
    public ?int $teLevel = null;

    #[ApiProperty(required: true)]
    public ?int $runs = null;

    #[ApiProperty(required: true)]
    public ?float $expectedBlueprintCopies = null;

    /** @var array{neededCopies: int, chance: float, attemptsFor80: int, attemptsFor90: int}|null */
    #[ApiProperty(required: true, schema: ProjectPlanSchema::INVENTION_CONFIDENCE)]
    public ?array $inventionConfidence = null;

    #[ApiProperty(required: true)]
    public bool $isFulfilled;

    /** @var list<array<string, mixed>> */
    #[ApiProperty(required: true, schema: ProjectPlanSchema::JOB_MATCH_LIST)]
    public array $jobMatches = [];

    #[ApiProperty(required: true)]
    public int $matchedRuns = 0;

    #[ApiProperty(required: true)]
    public int $deliveredRuns = 0;

    /** @var list<array<string, mixed>> */
    #[ApiProperty(required: true, schema: ProjectPlanSchema::PURCHASE_LIST)]
    public array $purchases = [];

    #[ApiProperty(required: true)]
    public int $purchasedQuantity = 0;

    /** @var list<array{participantId: string, characterName: string|null, quantity: int, isMine: bool}> */
    #[ApiProperty(required: true, schema: ProjectPlanSchema::RESERVATION_LIST)]
    public array $reservations = [];

    /** @var list<array{participantId: string, characterName: string|null, quantity: int, isMine: bool}> */
    #[ApiProperty(required: true, schema: ProjectPlanSchema::PENDING_CONTRIBUTION_LIST)]
    public array $pendingContributions = [];

    #[ApiProperty(required: true)]
    public int $reservedQuantity = 0;

    #[ApiProperty(required: true)]
    public int $freeQuantity = 0;
}
