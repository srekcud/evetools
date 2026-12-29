<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Project\ProjectMineralPlanProvider;

#[ApiResource(
    shortName: 'ProjectMineralPlan',
    description: 'Cost of the mineral basket of a project bought as minerals or as compressed ore to reprocess',
    operations: [
        new Get(
            uriTemplate: '/industry/projects/{projectId}/mineral-plan',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectMineralPlanProvider::class,
            openapi: new Model\Operation(
                summary: 'Compare buying the minerals of a project with buying compressed ore to reprocess',
                description: 'Returns the delivered cost and volume of the mineral basket bought as minerals and of the cheapest mix of compressed ore and direct mineral purchases, read with the reprocessing profile of the reader and an optional refineryTaxPercent between 0 and 100',
                tags: ['Group Industry - Material sourcing'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProjectMineralPlanResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true, schema: ['type' => 'string', 'enum' => ProjectViewSchema::MINERAL_PLANS])]
    public string $choice;

    /**
     * @var array{deliveredCost: ?float, volume: ?float, missingData: list<array{reason: string, typeId: ?int}>}
     */
    #[ApiProperty(required: true, schema: ProjectViewSchema::MINERAL_PLAN_MINERALS)]
    public array $minerals;

    /**
     * @var array<string, mixed>|null
     */
    #[ApiProperty(required: true, schema: ProjectViewSchema::MINERAL_PLAN_ORE_MIX)]
    public ?array $oreMix = null;

    #[ApiProperty(required: true, schema: ['type' => ['string', 'null'], 'enum' => [...ProjectViewSchema::MINERAL_PLAN_UNAVAILABLE_REASONS, null]])]
    public ?string $unavailableReason = null;

    #[ApiProperty(required: true)]
    public int $unpricedOreCount = 0;

    /**
     * @var list<array{skillTypeId: int, skillName: ?string}>
     */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ProjectViewSchema::MINERAL_PLAN_UNKNOWN_FAMILY])]
    public array $unknownFamilies = [];

    #[ApiProperty(required: true)]
    public bool $startedJobConsumptionUnknown = false;
}
