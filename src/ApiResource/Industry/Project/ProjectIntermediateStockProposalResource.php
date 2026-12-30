<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use App\State\Provider\Industry\Project\ProjectIntermediateStockProposalProvider;

#[ApiResource(
    shortName: 'ProjectIntermediateStockProposal',
    operations: [
        new Get(
            uriTemplate: '/industry/projects/{projectId}/intermediate-stock-proposal',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectIntermediateStockProposalProvider::class,
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProjectIntermediateStockProposalResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true, schema: ProjectOperationSchema::INTERMEDIATE_STOCK_STATE)]
    public string $state = 'ready';

    #[ApiProperty(required: true)]
    public ?string $unknownReason = null;

    /**
     * @var list<array{bomItemId: string, typeId: int, typeName: string, demandQuantity: int, remainingQuantity: int, personalQuantity: int, containerQuantity: int|null, stockQuantity: int, proposedQuantity: int, stockByStation: list<array{locationId: int, locationName: string, systemName: string|null, quantity: int, onSite: bool|null}>, plannedStationName: string|null}>
     */
    #[ApiProperty(required: true, schema: ProjectOperationSchema::INTERMEDIATE_STOCK_LINES)]
    public array $lines = [];
}
