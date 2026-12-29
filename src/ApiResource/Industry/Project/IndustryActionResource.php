<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Project\IndustryActionsProvider;

#[ApiResource(
    shortName: 'IndustryAction',
    description: 'Next action of each industry project of the connected pilot',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/actions',
            provider: IndustryActionsProvider::class,
            openapi: new Model\Operation(
                summary: 'List the action queue',
                description: 'Returns the next action of every project of the connected pilot, sorted by impact',
                tags: ['Group Industry - Actions'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
    paginationEnabled: false,
)]
class IndustryActionResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $projectId;

    #[ApiProperty(required: true)]
    public ?string $projectName = null;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => [...ProjectSchema::NEXT_ACTION_CODES, 'price_below_break_even', 'undercut_sell_order']])]
    public string $code;

    #[ApiProperty(required: true)]
    public bool $blocked;

    #[ApiProperty(required: true, schema: ['type' => ['string', 'null'], 'enum' => [...ProjectSchema::NEXT_ACTION_TABS, null]])]
    public ?string $tab = null;

    #[ApiProperty(required: true, schema: ['type' => ['string', 'null'], 'enum' => [...ProjectSchema::STATUSES, null]])]
    public ?string $targetStatus = null;

    #[ApiProperty(required: true)]
    public ?string $bomLineId = null;

    #[ApiProperty(required: true)]
    public ?int $typeId = null;

    #[ApiProperty(required: true)]
    public ?string $typeName = null;

    #[ApiProperty(required: true)]
    public ?int $quantity = null;

    #[ApiProperty(required: true)]
    public ?string $endsAt = null;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => ['warning', 'info', 'unknown']])]
    public string $severity;

    #[ApiProperty(required: true)]
    public ?float $impactIsk = null;

    #[ApiProperty(required: true)]
    public ?float $jitaUnitPrice = null;

    #[ApiProperty(required: true)]
    public ?float $breakEvenPerUnit = null;

    /** @var array<string, mixed>|null */
    #[ApiProperty(required: true, schema: ['type' => ['object', 'null']] + ProjectSchema::SELL_ORDER)]
    public ?array $undercutOrder = null;
}
