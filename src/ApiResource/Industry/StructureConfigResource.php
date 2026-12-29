<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\CreateStructureInput;
use App\ApiResource\Input\Industry\UpdateStructureInput;
use App\State\Processor\Industry\CreateStructureProcessor;
use App\State\Processor\Industry\DeleteStructureProcessor;
use App\State\Processor\Industry\UpdateStructureProcessor;
use App\State\Provider\Industry\StructureConfigCollectionProvider;
use App\State\Provider\Industry\StructureConfigProvider;
use App\State\Provider\Industry\StructureDeleteProvider;

#[ApiResource(
    shortName: 'IndustryStructure',
    description: 'Industry structure configurations',
    operations: [
        new Get(
            uriTemplate: '/industry/structures',
            provider: StructureConfigCollectionProvider::class,
            output: StructureConfigListResource::class,
            openapi: new Model\Operation(summary: 'List structures', description: 'Returns all structure configurations for the user', tags: ['Industry - Structures']),
        ),
        new Post(
            uriTemplate: '/industry/structures',
            processor: CreateStructureProcessor::class,
            input: CreateStructureInput::class,
            openapi: new Model\Operation(summary: 'Create structure', description: 'Creates a new structure configuration', tags: ['Industry - Structures']),
        ),
        new Patch(
            uriTemplate: '/industry/structures/{id}',
            provider: StructureConfigProvider::class,
            processor: UpdateStructureProcessor::class,
            input: UpdateStructureInput::class,
            openapi: new Model\Operation(summary: 'Update structure', description: 'Updates structure configuration', tags: ['Industry - Structures']),
        ),
        new Delete(
            uriTemplate: '/industry/structures/{id}',
            provider: StructureDeleteProvider::class,
            processor: DeleteStructureProcessor::class,
            openapi: new Model\Operation(summary: 'Delete structure', description: 'Deletes a structure configuration', tags: ['Industry - Structures']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class StructureConfigResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public string $name;

    #[ApiProperty(required: true)]
    public ?int $locationId = null;

    #[ApiProperty(required: true)]
    public ?int $solarSystemId = null;

    #[ApiProperty(required: true, schema: StructureSchema::SECURITY_TYPE)]
    public string $securityType;

    #[ApiProperty(required: true, schema: StructureSchema::STRUCTURE_TYPE)]
    public string $structureType;

    /** @var string[] */
    #[ApiProperty(required: true)]
    public array $rigs = [];

    #[ApiProperty(required: true)]
    public bool $isDefault = false;

    #[ApiProperty(required: true)]
    public bool $isCorporationStructure = false;

    #[ApiProperty(required: true)]
    public ?float $facilityTaxRate = null;

    #[ApiProperty(required: true)]
    public float $manufacturingMaterialBonus = 0.0;

    #[ApiProperty(required: true)]
    public float $reactionMaterialBonus = 0.0;

    #[ApiProperty(required: true)]
    public ?float $manufacturingTimeBonus = null;

    #[ApiProperty(required: true)]
    public ?float $reactionTimeBonus = null;

    #[ApiProperty(required: true)]
    public bool $hullToSpecify = false;

    /** @var list<string> */
    #[ApiProperty(required: true)]
    public array $unrecognisedRigs = [];

    #[ApiProperty(required: true)]
    public string $createdAt;
}
