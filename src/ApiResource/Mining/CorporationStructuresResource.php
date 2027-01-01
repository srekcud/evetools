<?php

declare(strict_types=1);

namespace App\ApiResource\Mining;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\State\Provider\Mining\CorporationStructuresProvider;

#[ApiResource(
    shortName: 'MiningCorporationStructures',
    operations: [
        new Get(
            uriTemplate: '/mining/corporation-structures',
            provider: CorporationStructuresProvider::class,
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
class CorporationStructuresResource
{
    /**
     * @var list<array{
     *     corporationId: int,
     *     access: string,
     *     lastSuccessAt: ?string,
     *     structures: list<array<string, mixed>>
     * }>
     */
    public array $corporations = [];
}
