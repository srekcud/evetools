<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelPilotDangerProvider;

#[ApiResource(
    shortName: 'IntelPilotDanger',
    operations: [
        new Get(
            uriTemplate: '/intel/pilots/danger',
            provider: IntelPilotDangerProvider::class,
            openapi: new Model\Operation(
                summary: 'Danger score and standing of pilots from their public zKillboard statistics',
                tags: ['Intel'],
                parameters: [
                    new Model\Parameter(name: 'ids', in: 'query', required: true, description: 'Comma separated character ids, at most 20', schema: ['type' => 'string']),
                ],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelPilotDanger
{
    private const array PILOT_SCHEMA = [
        'type' => 'object',
        'required' => ['characterId', 'state', 'score', 'level', 'shipsDestroyed', 'shipsLost', 'standing'],
        'properties' => [
            'characterId' => ['type' => 'integer'],
            'state' => ['type' => 'string'],
            'score' => ['type' => ['integer', 'null']],
            'level' => ['type' => ['string', 'null']],
            'shipsDestroyed' => ['type' => ['integer', 'null']],
            'shipsLost' => ['type' => ['integer', 'null']],
            'standing' => [
                'type' => 'object',
                'required' => ['state', 'value', 'source', 'reason'],
                'properties' => [
                    'state' => ['type' => 'string'],
                    'value' => ['type' => ['number', 'null']],
                    'source' => ['type' => ['string', 'null']],
                    'reason' => ['type' => ['string', 'null']],
                ],
            ],
        ],
    ];

    #[ApiProperty(identifier: true)]
    public string $id = 'pilot-danger';

    #[ApiProperty(required: true)]
    public ?int $retryAfterSeconds = null;

    /** @var list<array{characterId: int, state: string, score: ?int, level: ?string, shipsDestroyed: ?int, shipsLost: ?int, standing: array{state: string, value: ?float, source: ?string, reason: ?string}}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => self::PILOT_SCHEMA])]
    public array $pilots = [];
}
