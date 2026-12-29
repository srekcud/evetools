<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\CorporationStructureProvider;

#[ApiResource(
    shortName: 'CorporationStructure',
    description: 'Corporation shared structures',
    operations: [
        new Get(
            uriTemplate: '/industry/corporation-structures',
            provider: CorporationStructureProvider::class,
            output: CorporationStructureListResource::class,
            openapi: new Model\Operation(summary: 'Get corporation structures', description: 'Returns structures shared by corporation members', tags: ['Industry - Structures']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class CorporationStructureResource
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
    public bool $isCorporationOwned = false;

    #[ApiProperty(required: true)]
    public ?string $structureType = null;

    /** @var array<string, mixed>|null */
    #[ApiProperty(required: true, schema: StructureSchema::SHARED_CONFIG)]
    public ?array $sharedConfig = null;
}
