<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\ProductSearchProvider;
use App\State\Provider\Industry\BlacklistSearchProvider;

#[ApiResource(
    shortName: 'ProductSearch',
    description: 'Search for manufacturable products',
    operations: [
        new Get(
            uriTemplate: '/industry/search',
            provider: ProductSearchProvider::class,
            output: ProductSearchListResource::class,
            openapi: new Model\Operation(
                summary: 'Search products',
                description: 'Search for manufacturable products by name',
                tags: ['Industry - Configuration'],
                parameters: [
                    new Model\Parameter(name: 'q', in: 'query', required: true, schema: ['type' => 'string']),
                ],
            ),
        ),
        new Get(
            uriTemplate: '/industry/blacklist/search',
            provider: BlacklistSearchProvider::class,
            output: ProductSearchListResource::class,
            openapi: new Model\Operation(summary: 'Search blacklist items', description: 'Search for items to add to blacklist', tags: ['Industry - Configuration']),
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
class ProductSearchResource
{
    #[ApiProperty(required: true, identifier: true)]
    public int $typeId;

    #[ApiProperty(required: true)]
    public string $typeName;

    #[ApiProperty(required: true)]
    public bool $isT2 = false;
}
