<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelMapProvider;

#[ApiResource(
    shortName: 'IntelMap',
    operations: [
        new Get(
            uriTemplate: '/intel/map',
            provider: IntelMapProvider::class,
            openapi: new Model\Operation(summary: 'Solar systems and links around an origin system', tags: ['Intel']),
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
final class IntelMap
{
    #[ApiProperty(identifier: true)]
    public string $id = 'map';

    /** @var list<array<string, mixed>> */
    public array $systems = [];

    /** @var list<array{fromSolarSystemId: int, toSolarSystemId: int, viaAnsiblex: bool}> */
    public array $links = [];
}
