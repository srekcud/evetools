<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\FactoryStationCollectionProvider;

#[ApiResource(
    shortName: 'FactoryStation',
    description: 'Stations of the user with specialisation, cost index, access per character, lines in use and open projects',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/factory/stations',
            provider: FactoryStationCollectionProvider::class,
            paginationEnabled: false,
            openapi: new Model\Operation(summary: 'List my stations for the Factory page', tags: ['Industry - Factory']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class FactoryStationResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public string $name;

    #[ApiProperty(required: true)]
    public string $structureType;

    #[ApiProperty(required: true)]
    public string $securityType;

    #[ApiProperty(required: true)]
    public ?int $locationId = null;

    #[ApiProperty(required: true)]
    public ?int $solarSystemId = null;

    #[ApiProperty(required: true)]
    public ?string $solarSystemName = null;

    /** @var list<string> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['manufacturing', 'reaction']]])]
    public array $specialisations = [];

    #[ApiProperty(required: true)]
    public ?float $manufacturingCostIndex = null;

    #[ApiProperty(required: true)]
    public ?float $reactionCostIndex = null;

    /** @var list<array{characterId: int, characterName: string, status: string}> */
    #[ApiProperty(required: true, schema: FactorySchema::ACCESS)]
    public array $access = [];

    #[ApiProperty(required: true)]
    public ?int $linesInUse = null;

    /** @var list<array{id: string, name: string|null}> */
    #[ApiProperty(required: true)]
    public array $projects = [];
}
