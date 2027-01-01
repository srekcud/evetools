<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelRouteProvider;

#[ApiResource(
    shortName: 'IntelRoute',
    operations: [
        new Get(
            uriTemplate: '/intel/route',
            provider: IntelRouteProvider::class,
            openapi: new Model\Operation(
                summary: 'Shortest route between two solar systems and the shortest route that avoids some systems',
                tags: ['Intel'],
                parameters: [
                    new Model\Parameter(name: 'fromSolarSystemId', in: 'query', required: true, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'toSolarSystemId', in: 'query', required: true, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'useBridges', in: 'query', required: false, schema: ['type' => 'integer', 'enum' => [0, 1], 'default' => 1]),
                    new Model\Parameter(name: 'preference', in: 'query', required: false, description: 'Route kept beside the plain shortest one: shortest, safer (fewest low sec and null sec systems) or avoidHighSec', schema: ['type' => 'string', 'enum' => ['shortest', 'safer', 'avoidHighSec'], 'default' => 'shortest']),
                    new Model\Parameter(name: 'avoid', in: 'query', required: false, description: 'Comma separated solar system ids, at most 50', schema: ['type' => 'string']),
                ],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelRoute
{
    private const array PATH_SCHEMA = [
        'type' => ['object', 'null'],
        'required' => ['jumps', 'viaAnsiblexGate', 'systems'],
        'properties' => [
            'jumps' => ['type' => 'integer'],
            'viaAnsiblexGate' => ['type' => 'boolean'],
            'systems' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['solarSystemId', 'solarSystemName', 'viaAnsiblexFromPrevious'],
                    'properties' => [
                        'solarSystemId' => ['type' => 'integer'],
                        'solarSystemName' => ['type' => 'string'],
                        'viaAnsiblexFromPrevious' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ],
    ];

    #[ApiProperty(identifier: true)]
    public string $id = 'route';

    /** @var array{jumps: int, viaAnsiblexGate: bool, systems: list<array{solarSystemId: int, solarSystemName: string, viaAnsiblexFromPrevious: bool}>}|null */
    #[ApiProperty(required: true, schema: self::PATH_SCHEMA)]
    public ?array $shortest = null;

    /** @var array{jumps: int, viaAnsiblexGate: bool, systems: list<array{solarSystemId: int, solarSystemName: string, viaAnsiblexFromPrevious: bool}>}|null */
    #[ApiProperty(required: true, schema: self::PATH_SCHEMA)]
    public ?array $retained = null;
}
