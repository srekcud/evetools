<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Doctrine;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\Doctrine\RestockFleetDoctrineLossesInput;
use App\State\Processor\Industry\Doctrine\RestockFleetDoctrineLossesProcessor;

#[ApiResource(
    shortName: 'FleetDoctrineRestock',
    description: 'The stockpile targets raised by the doctrine hull losses of a period',
    operations: [
        new Post(
            uriTemplate: '/industry/doctrine-losses/restock',
            processor: RestockFleetDoctrineLossesProcessor::class,
            input: RestockFleetDoctrineLossesInput::class,
            openapi: new Model\Operation(
                summary: 'Raise stockpile targets by my doctrine hull losses',
                description: 'Reads the losses of the period again and adds, to the stockpile target of each lost doctrine hull, the number of times it was lost; a hull outside every doctrine is never added',
                tags: ['Fleet Doctrines'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class FleetDoctrineRestockResource
{
    #[ApiProperty(required: true)]
    public int $days = 0;

    /** @var list<array{typeId: int, typeName: string, addedQuantity: int, targetQuantity: int}> */
    #[ApiProperty(required: true, schema: ['type' => 'array', 'items' => FleetDoctrineLossesSchema::TARGET])]
    public array $targets = [];
}
