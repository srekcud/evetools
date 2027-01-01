<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Doctrine\FleetDoctrineCollectionProvider;

#[ApiResource(
    shortName: 'FleetDoctrineSummary',
    description: 'A fleet doctrine of the user with the number of pilots by flying verdict of each fit',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/doctrines',
            provider: FleetDoctrineCollectionProvider::class,
            openapi: new Model\Operation(
                summary: 'List my fleet doctrines',
                description: 'Lists the fleet doctrines of the user, each fit with the number of the characters of the user that can fly it, cannot, or whose skills are unknown',
                tags: ['Fleet Doctrines'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class FleetDoctrineSummaryResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public string $name = '';

    #[ApiProperty(required: true)]
    public string $createdAt;

    /** @var list<array{id: string, name: string, hullTypeId: int, hullName: string, countByVerdict: array<string, int>}> */
    #[ApiProperty(required: true, schema: FleetDoctrineSchema::SUMMARY_FITS)]
    public array $fits = [];
}
