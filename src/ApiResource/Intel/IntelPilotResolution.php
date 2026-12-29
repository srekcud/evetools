<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Intel\ResolveIntelPilotsInput;
use App\State\Processor\Intel\ResolveIntelPilotsProcessor;

#[ApiResource(
    shortName: 'IntelPilotResolution',
    operations: [
        new Post(
            uriTemplate: '/intel/pilots/resolve',
            status: 200,
            input: ResolveIntelPilotsInput::class,
            processor: ResolveIntelPilotsProcessor::class,
            openapi: new Model\Operation(
                summary: 'Corporation and alliance of the pilots the EVE API recognises by name',
                tags: ['Intel'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelPilotResolution
{
    private const array PILOT_SCHEMA = [
        'type' => 'object',
        'required' => ['name', 'characterId', 'corporationId', 'corporationName', 'allianceId', 'allianceName'],
        'properties' => [
            'name' => ['type' => 'string'],
            'characterId' => ['type' => 'integer'],
            'corporationId' => ['type' => 'integer'],
            'corporationName' => ['type' => 'string'],
            'allianceId' => ['type' => ['integer', 'null']],
            'allianceName' => ['type' => ['string', 'null']],
        ],
    ];

    /** @var list<array{name: string, characterId: int, corporationId: int, corporationName: string, allianceId: int|null, allianceName: string|null}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => self::PILOT_SCHEMA])]
    public array $pilots = [];
}
