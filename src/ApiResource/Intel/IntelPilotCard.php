<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelPilotCardProvider;

#[ApiResource(
    shortName: 'IntelPilotCard',
    operations: [
        new Get(
            uriTemplate: '/intel/pilots/card',
            provider: IntelPilotCardProvider::class,
            openapi: new Model\Operation(
                summary: 'Identity, standing, public character profile and zKillboard statistics of one pilot',
                tags: ['Intel'],
                parameters: [
                    new Model\Parameter(name: 'characterId', in: 'query', required: true, schema: ['type' => 'integer']),
                ],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelPilotCard
{
    private const array ORGANISATION_SCHEMA = [
        'type' => 'object',
        'required' => ['id', 'name'],
        'properties' => [
            'id' => ['type' => 'integer'],
            'name' => ['type' => 'string'],
        ],
    ];

    private const array STANDING_SCHEMA = [
        'type' => 'object',
        'required' => ['state', 'value', 'source', 'reason'],
        'properties' => [
            'state' => ['type' => 'string'],
            'value' => ['type' => ['number', 'null']],
            'source' => ['type' => ['string', 'null']],
            'reason' => ['type' => ['string', 'null']],
        ],
    ];

    private const array PROFILE_SCHEMA = [
        'type' => 'object',
        'required' => ['ageDays', 'securityStatus', 'recentCorporationCount'],
        'properties' => [
            'ageDays' => ['type' => ['integer', 'null']],
            'securityStatus' => ['type' => ['number', 'null']],
            'recentCorporationCount' => ['type' => ['integer', 'null']],
        ],
    ];

    private const array HOTDROP_SCHEMA = [
        'type' => 'object',
        'required' => ['state', 'retryAfterSeconds', 'hints', 'unknownHints'],
        'properties' => [
            'state' => ['type' => 'string'],
            'retryAfterSeconds' => ['type' => ['integer', 'null']],
            'hints' => ['type' => 'array', 'items' => ['type' => 'string']],
            'unknownHints' => ['type' => 'array', 'items' => ['type' => 'string']],
        ],
    ];

    private const array COMBAT_SCHEMA = [
        'type' => 'object',
        'required' => ['state', 'retryAfterSeconds', 'killCount', 'soloPercentage', 'averageGangSize', 'hourlyKills', 'systems', 'ships'],
        'properties' => [
            'state' => ['type' => 'string'],
            'retryAfterSeconds' => ['type' => ['integer', 'null']],
            'killCount' => ['type' => ['integer', 'null']],
            'soloPercentage' => ['type' => ['integer', 'null']],
            'averageGangSize' => ['type' => ['number', 'null']],
            'hourlyKills' => ['type' => 'array', 'items' => ['type' => 'integer']],
            'systems' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['solarSystemId', 'solarSystemName', 'kills'],
                    'properties' => [
                        'solarSystemId' => ['type' => 'integer'],
                        'solarSystemName' => ['type' => ['string', 'null']],
                        'kills' => ['type' => 'integer'],
                    ],
                ],
            ],
            'ships' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['shipTypeId', 'shipName', 'kills'],
                    'properties' => [
                        'shipTypeId' => ['type' => 'integer'],
                        'shipName' => ['type' => ['string', 'null']],
                        'kills' => ['type' => 'integer'],
                    ],
                ],
            ],
        ],
    ];

    private const array ZKILLBOARD_SCHEMA = [
        'type' => 'object',
        'required' => ['state', 'retryAfterSeconds', 'score', 'level', 'shipsDestroyed', 'shipsLost', 'recentKills', 'topShips', 'hints', 'hotdrop', 'combat', 'url'],
        'properties' => [
            'state' => ['type' => 'string'],
            'retryAfterSeconds' => ['type' => ['integer', 'null']],
            'score' => ['type' => ['integer', 'null']],
            'level' => ['type' => ['string', 'null']],
            'shipsDestroyed' => ['type' => ['integer', 'null']],
            'shipsLost' => ['type' => ['integer', 'null']],
            'recentKills' => ['type' => ['integer', 'null']],
            'topShips' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['shipTypeId', 'shipName', 'groupName', 'kills'],
                    'properties' => [
                        'shipTypeId' => ['type' => 'integer'],
                        'shipName' => ['type' => 'string'],
                        'groupName' => ['type' => 'string'],
                        'kills' => ['type' => 'integer'],
                    ],
                ],
            ],
            'hints' => ['type' => 'array', 'items' => ['type' => 'string']],
            'hotdrop' => self::HOTDROP_SCHEMA,
            'combat' => self::COMBAT_SCHEMA,
            'url' => ['type' => 'string'],
        ],
    ];

    #[ApiProperty(identifier: true)]
    public string $id = 'pilot-card';

    public int $characterId;

    public string $name;

    /** @var array{id: int, name: string} */
    #[ApiProperty(required: true, schema: self::ORGANISATION_SCHEMA)]
    public array $corporation;

    /** @var array{id: int, name: string}|null */
    #[ApiProperty(required: true, schema: [...self::ORGANISATION_SCHEMA, 'type' => ['object', 'null']])]
    public ?array $alliance = null;

    /** @var array{state: string, value: ?float, source: ?string, reason: ?string} */
    #[ApiProperty(required: true, schema: self::STANDING_SCHEMA)]
    public array $standing;

    /** @var array{ageDays: ?int, securityStatus: ?float, recentCorporationCount: ?int} */
    #[ApiProperty(required: true, schema: self::PROFILE_SCHEMA)]
    public array $profile;

    /** @var array{state: string, retryAfterSeconds: ?int, score: ?int, level: ?string, shipsDestroyed: ?int, shipsLost: ?int, recentKills: ?int, topShips: list<array{shipTypeId: int, shipName: string, groupName: string, kills: int}>, hints: list<string>, hotdrop: array{state: string, retryAfterSeconds: ?int, hints: list<string>, unknownHints: list<string>}, combat: array{state: string, retryAfterSeconds: ?int, killCount: ?int, soloPercentage: ?int, averageGangSize: ?float, hourlyKills: list<int>, systems: list<array{solarSystemId: int, solarSystemName: ?string, kills: int}>, ships: list<array{shipTypeId: int, shipName: ?string, kills: int}>}, url: string} */
    #[ApiProperty(required: true, schema: self::ZKILLBOARD_SCHEMA)]
    public array $zkillboard;
}
