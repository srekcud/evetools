<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Project\ProjectDistributionProvider;

#[ApiResource(
    shortName: 'ProjectDistribution',
    description: 'Profit distribution calculation for a group industry project',
    operations: [
        new Get(
            uriTemplate: '/industry/projects/{projectId}/distribution',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectDistributionProvider::class,
            openapi: new Model\Operation(
                summary: 'Get distribution',
                description: 'Returns the full profit distribution calculation for the project',
                tags: ['Group Industry - Distribution'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
class ProjectDistributionResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public float $totalRevenue;

    #[ApiProperty(required: true)]
    public float $marketRevenue = 0.0;

    #[ApiProperty(required: true)]
    public float $contractRevenue = 0.0;

    #[ApiProperty(required: true)]
    public ?float $contractFees = 0.0;

    #[ApiProperty(required: true)]
    public ?float $brokerFee;

    #[ApiProperty(required: true)]
    public ?float $salesTax;

    #[ApiProperty(required: true)]
    public ?float $netRevenue;

    #[ApiProperty(required: true)]
    public ?float $totalProjectCost;

    #[ApiProperty(required: true)]
    public ?float $committedCost;

    #[ApiProperty(required: true)]
    public ?float $marginPercent;

    #[ApiProperty(required: true)]
    public bool $awaitingSales = false;

    /**
     * @var list<array{typeId: int, typeName: string, unsoldQuantity: int, lastUnitPrice: float|null}>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectLedgerSchema::UNSOLD_PRODUCT])]
    public array $unsoldProducts = [];

    /**
     * @var list<array{typeId: int, typeName: string, quantity: int, revenue: float}>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectLedgerSchema::UNMATCHED_SALE])]
    public array $unmatchedSales = [];

    #[ApiProperty(required: true)]
    public ?float $projectedMarginPercent = null;

    #[ApiProperty(required: true)]
    public ?float $breakEvenPerUnit = null;

    #[ApiProperty(required: true, schema: ProjectLedgerSchema::UNKNOWN_COST_REASON)]
    public ?string $breakEvenUnknownReason = null;

    #[ApiProperty(required: true)]
    public ?float $costPerUnit = null;

    #[ApiProperty(required: true, schema: ProjectLedgerSchema::UNKNOWN_COST_REASON)]
    public ?string $costPerUnitUnknownReason = null;

    #[ApiProperty(required: true)]
    public bool $surplusStored = false;

    #[ApiProperty(required: true)]
    public ?float $storedSurplusValue = null;

    /**
     * @var list<array{bomLineId: string, typeId: int, typeName: string, quantity: int}>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectLedgerSchema::UNCLAIMED_STOCK_LINE])]
    public array $unclaimedStockLines = [];

    /**
     * @var list<array{
     *     memberId: string,
     *     characterName: string|null,
     *     totalCostsEngaged: float|null,
     *     materialCosts: float|null,
     *     jobInstallCosts: float|null,
     *     bpcCosts: float|null,
     *     lineRentalCosts: float|null,
     *     courierCosts: float|null,
     *     sharePercent: float|null,
     *     profitPart: float|null,
     *     payoutTotal: float|null,
     * }>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectLedgerSchema::MEMBER_DISTRIBUTION])]
    public array $members = [];
}
