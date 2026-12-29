<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\SellMarketProvider;

#[ApiResource(
    shortName: 'IndustrySellMarket',
    operations: [
        new Get(
            uriTemplate: '/industry/sell-markets/{typeId}',
            provider: SellMarketProvider::class,
            openapi: new Model\Operation(
                summary: 'Compare the sell markets of a type',
                tags: ['Industry - Profit'],
                parameters: [
                    new Model\Parameter(name: 'typeId', in: 'path', required: true, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'quantity', in: 'query', required: true, schema: ['type' => 'integer', 'minimum' => 1]),
                ],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class SellMarketResource
{
    #[ApiProperty(required: true, identifier: true)]
    public int $typeId = 0;

    #[ApiProperty(required: true)]
    public ?string $typeName = null;

    #[ApiProperty(required: true)]
    public int $quantity = 0;

    #[ApiProperty(required: true)]
    public float $sellShareOfDailyVolume = 0.0;

    /** @var list<array{key: string, name: string, unitPrice: ?float, coveragePercent: ?float, dailyVolume: ?float, volumeKind: string, feeRate: ?float, netUnitPrice: ?float, daysToSell: ?float}> */
    #[ApiProperty(required: true, schema: MarketSchema::SELL_MARKETS)]
    public array $markets = [];

    /** @var array{averageUnitPrice: ?float, coveragePercent: ?float, netUnitPrice: ?float}|null */
    #[ApiProperty(required: true, schema: MarketSchema::IMMEDIATE_SALE)]
    public ?array $immediateSale = null;
}
