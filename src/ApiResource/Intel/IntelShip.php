<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelShipProvider;

#[ApiResource(
    shortName: 'IntelShip',
    operations: [
        new Get(
            uriTemplate: '/intel/ships',
            provider: IntelShipProvider::class,
            cacheHeaders: ['max_age' => 3600],
            openapi: new Model\Operation(summary: 'Published ship names, for the chat log parser', tags: ['Intel']),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelShip
{
    #[ApiProperty(identifier: true)]
    public string $id = 'ships';

    /** @var list<string> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => ['type' => 'string']])]
    public array $ships = [];
}
