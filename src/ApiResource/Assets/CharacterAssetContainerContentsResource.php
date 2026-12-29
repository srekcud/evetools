<?php

declare(strict_types=1);

namespace App\ApiResource\Assets;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Assets\AssetContainerContentsProvider;

#[ApiResource(
    shortName: 'CharacterAssetContainerContents',
    description: 'Direct contents of one container of the assets of a character',
    operations: [
        new Get(
            uriTemplate: '/me/characters/{characterId}/assets/containers/{itemId}',
            uriVariables: [
                'characterId' => new Link(fromClass: self::class, identifiers: ['characterId']),
                'itemId' => new Link(fromClass: self::class, identifiers: ['itemId']),
            ],
            provider: AssetContainerContentsProvider::class,
            openapi: new Model\Operation(summary: 'List the direct contents of a character asset container', tags: ['Inventory']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
final class CharacterAssetContainerContentsResource implements AssetBrowseResource
{
    #[ApiProperty(identifier: true)]
    public string $characterId;

    #[ApiProperty(identifier: true)]
    public int $itemId;

    /** @var list<AssetBrowseItemResource> */
    public array $items = [];
}
