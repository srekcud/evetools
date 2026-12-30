<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Project\LineRentalSuggestionProvider;

#[ApiResource(
    shortName: 'LineRentalSuggestion',
    description: 'Suggested value of the line rental of a bill of materials line, computed from the rate schedules',
    operations: [
        new Get(
            uriTemplate: '/industry/projects/{projectId}/line-rental-suggestions/{id}',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
                'id' => new Link(fromClass: self::class),
            ],
            provider: LineRentalSuggestionProvider::class,
            openapi: new Model\Operation(
                summary: 'Get the line rental suggestion of a line',
                description: 'Returns the line rental value suggested for the current user on a bill of materials line, or the reason it is unknown (accepted member or owner only)',
                tags: ['Group Industry - Contributions'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
class LineRentalSuggestionResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public string $bomItemId;

    #[ApiProperty(required: true)]
    public ?float $suggestedValue = null;

    #[ApiProperty(required: true, schema: ProjectOperationSchema::LINE_RENTAL_UNKNOWN_REASON)]
    public ?string $unknownReason = null;

    #[ApiProperty(required: true, schema: ProjectOperationSchema::LINE_RENTAL_CATEGORY)]
    public ?string $category = null;

    #[ApiProperty(required: true)]
    public ?float $days = null;

    #[ApiProperty(required: true)]
    public ?int $runs = null;

    #[ApiProperty(required: true)]
    public ?float $dayFactor = null;

    #[ApiProperty(required: true)]
    public ?float $ratePerRun = null;
}
