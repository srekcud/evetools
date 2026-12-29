<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelBridgeProvider;

#[ApiResource(
    shortName: 'IntelBridge',
    operations: [
        new Get(
            uriTemplate: '/intel/bridges',
            provider: IntelBridgeProvider::class,
            openapi: new Model\Operation(
                summary: 'Ansiblex jump gates of the alliance of the main character',
                tags: ['Intel'],
                parameters: [
                    new Model\Parameter(name: 'originSolarSystemId', in: 'query', required: false, schema: ['type' => 'integer']),
                ],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelBridge
{
    private const array END_SCHEMA = [
        'type' => 'object',
        'required' => ['solarSystemId', 'solarSystemName', 'regionName'],
        'properties' => [
            'solarSystemId' => ['type' => 'integer'],
            'solarSystemName' => ['type' => 'string'],
            'regionName' => ['type' => ['string', 'null']],
        ],
    ];

    private const array BRIDGE_SCHEMA = [
        'type' => 'object',
        'required' => ['structureId', 'name', 'source', 'destination', 'lastSeenAt', 'stale', 'jumpsFromOrigin'],
        'properties' => [
            'structureId' => ['type' => 'integer'],
            'name' => ['type' => 'string'],
            'source' => self::END_SCHEMA,
            'destination' => self::END_SCHEMA,
            'lastSeenAt' => ['type' => ['string', 'null']],
            'stale' => ['type' => 'boolean'],
            'jumpsFromOrigin' => ['type' => ['integer', 'null']],
        ],
    ];

    #[ApiProperty(identifier: true)]
    public string $id = 'bridges';

    #[ApiProperty(required: true)]
    public ?int $allianceId = null;

    /** @var list<array{structureId: int, name: string, source: array{solarSystemId: int, solarSystemName: string, regionName: string|null}, destination: array{solarSystemId: int, solarSystemName: string, regionName: string|null}, lastSeenAt: string|null, stale: bool, jumpsFromOrigin: int|null}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => self::BRIDGE_SCHEMA])]
    public array $bridges = [];
}
