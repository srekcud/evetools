<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Doctrine\FleetDoctrineLossesProvider;

#[ApiResource(
    shortName: 'FleetDoctrineLosses',
    description: 'The ships the characters of the user lost in a period, counted against the hulls of the fleet doctrines of the user',
    operations: [
        new Get(
            uriTemplate: '/industry/doctrine-losses',
            provider: FleetDoctrineLossesProvider::class,
            openapi: new Model\Operation(
                summary: 'Read my recent ship losses against my fleet doctrines',
                description: 'Reads the recent killmails of each character of the user that granted the killmails scope and counts their lost hulls; a hull that belongs to a doctrine is a restock need, any other hull is only listed. A character that could not be read says why instead of counting zero losses',
                tags: ['Fleet Doctrines'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class FleetDoctrineLossesResource
{
    #[ApiProperty(required: true)]
    public int $days = 0;

    /** @var list<array{hullTypeId: int, hullName: ?string, losses: int, doctrineNames: list<string>, inDoctrine: bool}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => FleetDoctrineLossesSchema::HULL])]
    public array $hulls = [];

    /** @var list<array{characterId: int, characterName: string, status: string, lossCount: ?int}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => FleetDoctrineLossesSchema::CHARACTER])]
    public array $characters = [];
}
