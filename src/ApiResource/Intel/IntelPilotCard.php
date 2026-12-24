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
                summary: 'Identity, standing and zKillboard statistics of one pilot',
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
    #[ApiProperty(identifier: true)]
    public string $id = 'pilot-card';

    public int $characterId;

    public string $name;

    /** @var array{id: int, name: string} */
    public array $corporation;

    /** @var array{id: int, name: string}|null */
    public ?array $alliance = null;

    /** @var array{state: string, value: ?float, source: ?string, reason: ?string} */
    public array $standing;

    /** @var array{state: string, retryAfterSeconds: ?int, score: ?int, level: ?string, shipsDestroyed: ?int, shipsLost: ?int, recentKills: ?int, topShips: list<array{shipTypeId: int, shipName: string, groupName: string, kills: int}>, hints: list<string>, url: string} */
    public array $zkillboard;
}
