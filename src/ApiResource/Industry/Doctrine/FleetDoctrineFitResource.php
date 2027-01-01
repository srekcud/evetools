<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Processor\Industry\Doctrine\DeleteFleetDoctrineFitProcessor;
use App\State\Provider\Industry\Doctrine\FleetDoctrineFitItemProvider;

#[ApiResource(
    shortName: 'FleetDoctrineFit',
    description: 'An EFT fit of a fleet doctrine',
    operations: [
        new Delete(
            uriTemplate: '/industry/doctrines/{doctrineId}/fits/{id}',
            uriVariables: [
                'doctrineId' => new Link(fromClass: FleetDoctrineResource::class),
                'id' => new Link(fromClass: self::class),
            ],
            provider: FleetDoctrineFitItemProvider::class,
            processor: DeleteFleetDoctrineFitProcessor::class,
            openapi: new Model\Operation(
                summary: 'Delete a fit of a fleet doctrine',
                description: 'Deletes the fit; the last fit of a doctrine cannot be deleted, delete the doctrine instead',
                tags: ['Fleet Doctrines'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class FleetDoctrineFitResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true)]
    public string $name = '';
}
