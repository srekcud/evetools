<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelRouteDangerProvider;

#[ApiResource(
    shortName: 'IntelRouteDanger',
    operations: [
        new Get(
            uriTemplate: '/intel/route-danger',
            provider: IntelRouteDangerProvider::class,
            openapi: new Model\Operation(
                summary: 'Gate camp hints read from the last hour of zKillboard killmails of solar systems',
                tags: ['Intel'],
                parameters: [
                    new Model\Parameter(name: 'ids', in: 'query', required: true, description: 'Comma separated solar system ids, at most 20', schema: ['type' => 'string']),
                ],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelRouteDanger
{
    private const array SYSTEM_SCHEMA = [
        'type' => 'object',
        'required' => ['solarSystemId', 'state', 'hints', 'killCount', 'lastKillAt', 'readAt'],
        'properties' => [
            'solarSystemId' => ['type' => 'integer'],
            'state' => ['type' => 'string', 'enum' => ['ready', 'pending', 'unknown']],
            'hints' => ['type' => ['array', 'null'], 'items' => ['type' => 'string', 'enum' => ['interdictor', 'smartbomb', 'gate_kill']]],
            'killCount' => ['type' => ['integer', 'null']],
            'lastKillAt' => ['type' => ['string', 'null']],
            'readAt' => ['type' => ['string', 'null']],
        ],
    ];

    #[ApiProperty(identifier: true)]
    public string $id = 'route-danger';

    #[ApiProperty(required: true)]
    public ?int $retryAfterSeconds = null;

    /** @var list<array{solarSystemId: int, state: string, hints: ?list<string>, killCount: ?int, lastKillAt: ?string, readAt: ?string}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => self::SYSTEM_SCHEMA])]
    public array $systems = [];
}
