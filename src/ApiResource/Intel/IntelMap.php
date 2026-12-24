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
            openapi: new Model\Operation(
                summary: 'Solar systems and links around an origin system',
                tags: ['Intel'],
                parameters: [
                    new Model\Parameter(name: 'originSolarSystemId', in: 'query', required: true, schema: ['type' => 'integer']),
                    new Model\Parameter(name: 'range', in: 'query', required: true, schema: ['type' => 'integer', 'enum' => [2, 3, 5, 8]]),
                ],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelMap
{
    #[ApiProperty(identifier: true)]
    public string $id = 'map';

    /** @var list<array{solarSystemId: int, solarSystemName: string, security: float, regionId: int, regionName: string, x: float|null, z: float|null, jumps: int}> */
    public array $systems = [];

    /** @var list<array{fromSolarSystemId: int, toSolarSystemId: int, viaAnsiblex: bool}> */
    public array $links = [];
}
