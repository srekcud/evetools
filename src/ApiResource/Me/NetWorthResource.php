<?php

declare(strict_types=1);

namespace App\ApiResource\Me;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Me\NetWorthProvider;

#[ApiResource(
    shortName: 'NetWorth',
    description: 'Inventory and market order value of the user characters',
    operations: [
        new Get(
            uriTemplate: '/me/net-worth',
            provider: NetWorthProvider::class,
            openapi: new Model\Operation(summary: 'Get the net worth breakdown', description: 'Returns the inventory value at the Jita sell price and the value of the market orders of all characters', tags: ['Account & Characters']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class NetWorthResource
{
    #[ApiProperty(identifier: true)]
    public string $id = 'current';

    public int $characterCount = 0;

    public int $inventoryCharactersSynced = 0;

    public int $inventoryCharactersNeverSynced = 0;

    public float $inventoryValue = 0.0;

    public int $inventoryUnpricedTypeCount = 0;

    public float $sellOrdersValue = 0.0;

    public float $buyOrdersValue = 0.0;
}
