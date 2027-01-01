<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\Doctrine\AddFleetDoctrineFitsInput;
use App\ApiResource\Input\Industry\Doctrine\CreateFleetDoctrineInput;
use App\State\Processor\Industry\Doctrine\AddFleetDoctrineFitsProcessor;
use App\State\Processor\Industry\Doctrine\CreateFleetDoctrineProcessor;
use App\State\Processor\Industry\Doctrine\DeleteFleetDoctrineProcessor;
use App\State\Provider\Industry\Doctrine\FleetDoctrineItemProvider;

#[ApiResource(
    shortName: 'FleetDoctrine',
    description: 'A fleet doctrine of the user: EFT fits with their skill requirements and the flying verdict of each character of the user',
    operations: [
        new Get(
            uriTemplate: '/industry/doctrines/{id}',
            uriVariables: ['id' => new Link(fromClass: self::class)],
            provider: FleetDoctrineItemProvider::class,
            openapi: new Model\Operation(
                summary: 'Read a fleet doctrine',
                description: 'Gives the fits of the doctrine, the skills each fit requires and, for each character of the user, whether it can fly the fit and the skills it lacks',
                tags: ['Fleet Doctrines'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/doctrines',
            processor: CreateFleetDoctrineProcessor::class,
            input: CreateFleetDoctrineInput::class,
            openapi: new Model\Operation(
                summary: 'Create a fleet doctrine from EFT fits',
                description: 'Reads the pasted EFT text, one fit per header, and stores them in a new doctrine; a hull that is not a published ship refuses the whole paste',
                tags: ['Fleet Doctrines'],
            ),
        ),
        new Post(
            uriTemplate: '/industry/doctrines/{id}/fits',
            uriVariables: ['id' => new Link(fromClass: self::class)],
            processor: AddFleetDoctrineFitsProcessor::class,
            input: AddFleetDoctrineFitsInput::class,
            openapi: new Model\Operation(
                summary: 'Add EFT fits to a fleet doctrine',
                description: 'Reads the pasted EFT text and appends its fits to the doctrine, within the limit of fits of a doctrine',
                tags: ['Fleet Doctrines'],
            ),
        ),
        new Delete(
            uriTemplate: '/industry/doctrines/{id}',
            uriVariables: ['id' => new Link(fromClass: self::class)],
            provider: FleetDoctrineItemProvider::class,
            processor: DeleteFleetDoctrineProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete a fleet doctrine',
                description: 'Deletes the doctrine with its fits',
                tags: ['Fleet Doctrines'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class FleetDoctrineResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public string $name = '';

    #[ApiProperty(required: true)]
    public string $createdAt;

    /** @var list<array{id: string, name: string, hullTypeId: int, hullName: string, entries: list<array{typeId: int, typeName: string, kind: string}>, unresolvedNames: list<string>, requirements: list<array{skillId: int, skillName: ?string, level: int}>, pilots: list<array{characterId: int, characterName: string, verdict: string, gaps: list<array{skillId: int, skillName: ?string, requiredLevel: int, heldLevel: ?int}>}>, countByVerdict: array<string, int>}> */
    #[ApiProperty(required: true, schema: FleetDoctrineSchema::FITS)]
    public array $fits = [];
}
