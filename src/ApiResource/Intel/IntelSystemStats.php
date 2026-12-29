<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelSystemStatsProvider;

#[ApiResource(
    shortName: 'IntelSystemStats',
    operations: [
        new Get(
            uriTemplate: '/intel/system-stats',
            provider: IntelSystemStatsProvider::class,
            openapi: new Model\Operation(
                summary: 'Ship, pod and NPC kills and jumps of the last hour for some solar systems',
                tags: ['Intel'],
                parameters: [
                    new Model\Parameter(name: 'ids', in: 'query', required: true, description: 'Comma separated solar system ids, at most 50', schema: ['type' => 'string']),
                ],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelSystemStats
{
    private const array SYSTEM_SCHEMA = [
        'type' => 'object',
        'required' => ['solarSystemId', 'shipKills', 'podKills', 'npcKills', 'jumps'],
        'properties' => [
            'solarSystemId' => ['type' => 'integer'],
            'shipKills' => ['type' => 'integer'],
            'podKills' => ['type' => 'integer'],
            'npcKills' => ['type' => 'integer'],
            'jumps' => ['type' => 'integer'],
        ],
    ];

    #[ApiProperty(identifier: true)]
    public string $id = 'system-stats';

    /** @var list<array{solarSystemId: int, shipKills: int, podKills: int, npcKills: int, jumps: int}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => self::SYSTEM_SCHEMA])]
    public array $systems = [];
}
