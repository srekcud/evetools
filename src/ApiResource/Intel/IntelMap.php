<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelMapProvider;

#[ApiResource(
    shortName: 'IntelMap',
    operations: [
        new Get(
            uriTemplate: '/intel/map',
            provider: IntelMapProvider::class,
            openapi: new Model\Operation(
                summary: 'Solar systems and links around an origin system',
                tags: ['Intel'],
                parameters: [
                    new Model\Parameter(name: 'originSolarSystemId', in: 'query', required: true, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'range', in: 'query', required: true, schema: ['type' => 'integer', 'enum' => [2, 3, 5, 8]]),
                ],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelMap
{
    private const array SYSTEM_SCHEMA = [
        'type' => 'object',
        'required' => ['solarSystemId', 'solarSystemName', 'security', 'regionId', 'regionName', 'x', 'z', 'x2d', 'y2d', 'jumps'],
        'properties' => [
            'solarSystemId' => ['type' => 'integer'],
            'solarSystemName' => ['type' => 'string'],
            'security' => ['type' => 'number'],
            'regionId' => ['type' => 'integer'],
            'regionName' => ['type' => 'string'],
            'x' => ['type' => ['number', 'null']],
            'z' => ['type' => ['number', 'null']],
            'x2d' => ['type' => ['number', 'null']],
            'y2d' => ['type' => ['number', 'null']],
            'jumps' => ['type' => 'integer'],
        ],
    ];

    private const array LINK_SCHEMA = [
        'type' => 'object',
        'required' => ['fromSolarSystemId', 'toSolarSystemId', 'viaAnsiblex'],
        'properties' => [
            'fromSolarSystemId' => ['type' => 'integer'],
            'toSolarSystemId' => ['type' => 'integer'],
            'viaAnsiblex' => ['type' => 'boolean'],
        ],
    ];

    #[ApiProperty(identifier: true)]
    public string $id = 'map';

    /** @var list<array{solarSystemId: int, solarSystemName: string, security: float, regionId: int, regionName: string, x: float|null, z: float|null, x2d: float|null, y2d: float|null, jumps: int}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => self::SYSTEM_SCHEMA])]
    public array $systems = [];

    /** @var list<array{fromSolarSystemId: int, toSolarSystemId: int, viaAnsiblex: bool}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => self::LINK_SCHEMA])]
    public array $links = [];
}
