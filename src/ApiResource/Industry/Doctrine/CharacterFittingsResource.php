<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Doctrine\CharacterFittingsProvider;

#[ApiResource(
    shortName: 'CharacterFittings',
    description: 'The fittings saved in game by each character of the user, as EFT texts ready to be pasted into a fleet doctrine',
    operations: [
        new Get(
            uriTemplate: '/industry/character-fittings',
            provider: CharacterFittingsProvider::class,
            openapi: new Model\Operation(
                summary: 'Read the fittings saved in game by my characters',
                description: 'Reads the saved fittings of each character of the user that granted the fittings scope and gives each of them as an EFT text. A character that could not be read says why instead of listing no fitting',
                tags: ['Fleet Doctrines'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class CharacterFittingsResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id = 'me';

    /** @var list<array{characterId: int, characterName: string, status: string, fittings: list<array{fittingId: int, name: string, hullTypeId: int, hullName: string, itemCount: int, eft: string}>}> */
    #[ApiProperty(required: true, schema: CharacterFittingsSchema::CHARACTERS)]
    public array $characters = [];
}
