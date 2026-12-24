<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Intel\IntelBridgeProvider;

#[ApiResource(
    shortName: 'IntelBridge',
    operations: [
        new Get(
            uriTemplate: '/intel/bridges',
            provider: IntelBridgeProvider::class,
            openapi: new Model\Operation(
                summary: 'Ansiblex jump gates of the alliance of the main character',
                tags: ['Intel'],
                parameters: [
                    new Model\Parameter(name: 'originSolarSystemId', in: 'query', required: false, schema: ['type' => 'integer']),
                ],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
final class IntelBridge
{
    #[ApiProperty(identifier: true)]
    public string $id = 'bridges';

    public ?int $allianceId = null;

    /** @var list<array{structureId: int, name: string, source: array{solarSystemId: int, solarSystemName: string, regionName: string|null}, destination: array{solarSystemId: int, solarSystemName: string, regionName: string|null}, lastSeenAt: string|null, stale: bool, jumpsFromOrigin: int|null}> */
    public array $bridges = [];
}
