<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\ProductRelicsProvider;

#[ApiResource(
    shortName: 'ProductRelics',
    description: 'Relics a product can be invented from',
    operations: [
        new Get(
            uriTemplate: '/industry/products/{typeId}/relics',
            uriVariables: ['typeId' => new Link(fromClass: self::class)],
            provider: ProductRelicsProvider::class,
            openapi: new Model\Operation(
                summary: 'List the relics of a product',
                description: 'Returns every relic the product is invented from, the default one (highest runs) first; empty when the product is not invented from a relic',
                tags: ['Industry - Configuration'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProductRelicsResource
{
    #[ApiProperty(identifier: true)]
    public int $typeId;

    /** @var list<array{typeId: int, name: ?string, baseProbability: ?float, runs: int}> */
    public array $relics = [];
}
