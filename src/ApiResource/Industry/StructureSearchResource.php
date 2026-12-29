<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\StructureSearchProvider;

#[ApiResource(
    shortName: 'StructureSearch',
    description: 'Search structures via ESI',
    operations: [
        new Get(
            uriTemplate: '/industry/search-structure',
            provider: StructureSearchProvider::class,
            output: StructureSearchListResource::class,
            openapi: new Model\Operation(
                summary: 'Search structures',
                description: 'Search for structures by name via ESI',
                tags: ['Industry - Structures'],
                parameters: [
                    new Model\Parameter(name: 'q', in: 'query', required: true, schema: ['type' => 'string', 'minLength' => 3]),
                ],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class StructureSearchResource
{
    #[ApiProperty(required: true, identifier: true)]
    public int $locationId;

    #[ApiProperty(required: true)]
    public string $locationName;

    #[ApiProperty(required: true)]
    public ?int $solarSystemId = null;

    #[ApiProperty(required: true)]
    public ?string $solarSystemName = null;

    #[ApiProperty(required: true)]
    public ?string $structureType = null;

    #[ApiProperty(required: true)]
    public ?int $typeId = null;

    #[ApiProperty(required: true)]
    public bool $isCorporationOwned = false;
}
