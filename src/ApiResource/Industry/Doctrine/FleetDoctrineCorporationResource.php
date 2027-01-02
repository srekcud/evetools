<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Doctrine\FleetDoctrineCorporationProvider;

#[ApiResource(
    shortName: 'FleetDoctrineCorporation',
    description: 'The flying verdicts, against a fleet doctrine of the user, of the characters of the corporation members who chose to share their skills',
    operations: [
        new Get(
            uriTemplate: '/industry/doctrines/{id}/corporation',
            uriVariables: ['id' => new Link(fromClass: self::class)],
            provider: FleetDoctrineCorporationProvider::class,
            openapi: new Model\Operation(
                summary: 'Read the corporation board of a fleet doctrine',
                description: 'For each player corporation of the user, gives each fit of the doctrine with the characters of the users of that corporation who opted in to share their skills: the flying verdict and the skills they lack, never their skill sheet. A character whose skills were never synchronised is unknown, not unable to fly',
                tags: ['Fleet Doctrines'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class FleetDoctrineCorporationResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    /** Whether the characters of the user are themselves shared on the corporation boards. */
    #[ApiProperty(required: true)]
    public bool $sharingEnabled = false;

    /** @var list<array{corporationId: int, corporationName: string, fits: list<array{id: string, name: string, hullTypeId: int, hullName: string, pilots: list<array{characterId: int, characterName: string, verdict: string, missingSkills: list<array{skillId: int, skillName: ?string, requiredLevel: int}>}>, countByVerdict: array<string, int>}>}> */
    #[ApiProperty(required: true, schema: FleetDoctrineCorporationSchema::CORPORATIONS)]
    public array $corporations = [];
}
