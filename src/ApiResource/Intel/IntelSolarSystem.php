<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelSolarSystemProvider;

#[ApiResource(
    shortName: 'IntelSolarSystem',
    operations: [
        new Get(
            uriTemplate: '/intel/solar-systems',
            provider: IntelSolarSystemProvider::class,
            cacheHeaders: ['max_age' => 3600],
            openapi: new Model\Operation(summary: 'Every solar system id and name, for the chat log parser', tags: ['Intel']),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelSolarSystem
{
    #[ApiProperty(identifier: true)]
    public string $id = 'solar-systems';

    /** @var list<array{solarSystemId: int, solarSystemName: string}> */
    public array $systems = [];
}
