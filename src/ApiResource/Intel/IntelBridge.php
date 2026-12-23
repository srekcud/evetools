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
            openapi: new Model\Operation(summary: 'Ansiblex jump gates of the alliance of the main character', tags: ['Intel']),
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
final class IntelBridge
{
    #[ApiProperty(identifier: true)]
    public string $id = 'bridges';

    public ?int $allianceId = null;

    /** @var list<array<string, mixed>> */
    public array $bridges = [];
}
