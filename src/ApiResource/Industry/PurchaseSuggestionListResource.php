<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Industry\Project\IndustryProjectResource;
use App\ApiResource\Industry\Project\ProjectOperationSchema;
use App\State\Provider\Industry\PurchaseSuggestionProvider;

#[ApiResource(
    shortName: 'PurchaseSuggestionList',
    description: 'Purchase suggestions from wallet transactions matching the products of the project BOM lines',
    operations: [
        new Get(
            uriTemplate: '/industry/projects/{projectId}/purchase-suggestions',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: PurchaseSuggestionProvider::class,
            openapi: new Model\Operation(summary: 'Get purchase suggestions', description: 'Returns wallet transactions matching the products of the BOM lines', tags: ['Industry - Projects']),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
class PurchaseSuggestionListResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    /** @var PurchaseSuggestionResource[] */
    #[ApiProperty(required: true, schema: ProjectOperationSchema::PURCHASE_SUGGESTIONS)]
    public array $suggestions = [];

    #[ApiProperty(required: true)]
    public int $totalCount = 0;

    /** @var WalletReadingResource[] */
    #[ApiProperty(required: true, schema: ProjectOperationSchema::WALLET_READINGS)]
    public array $walletReadings = [];
}
