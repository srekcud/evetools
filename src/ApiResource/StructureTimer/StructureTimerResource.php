<?php

declare(strict_types=1);

namespace App\ApiResource\StructureTimer;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\StructureTimer\CreateStructureTimerInput;
use App\State\Processor\StructureTimer\CreateStructureTimerProcessor;
use App\State\Processor\StructureTimer\DeleteStructureTimerProcessor;
use App\State\Provider\StructureTimer\StructureTimerCollectionProvider;
use App\State\Provider\StructureTimer\StructureTimerDeleteProvider;

#[ApiResource(
    shortName: 'StructureTimer',
    description: 'Corporation structure timer board',
    operations: [
        new GetCollection(
            uriTemplate: '/structure-timers',
            provider: StructureTimerCollectionProvider::class,
            openapi: new Model\Operation(
                summary: 'List the structure timers of the corporations of my characters',
                tags: ['Structures - Timers'],
            ),
        ),
        new Post(
            uriTemplate: '/structure-timers',
            input: CreateStructureTimerInput::class,
            processor: CreateStructureTimerProcessor::class,
            openapi: new Model\Operation(
                summary: 'Add a structure timer by hand',
                tags: ['Structures - Timers'],
            ),
        ),
        new Delete(
            uriTemplate: '/structure-timers/{id}',
            provider: StructureTimerDeleteProvider::class,
            processor: DeleteStructureTimerProcessor::class,
            openapi: new Model\Operation(
                summary: 'Remove a structure timer',
                tags: ['Structures - Timers'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
class StructureTimerResource
{
    #[ApiProperty(identifier: true)]
    public string $id;

    public int $corporationId;

    public ?int $structureId = null;

    public ?int $structureTypeId = null;

    public ?string $structureTypeName = null;

    public ?int $solarSystemId = null;

    public ?string $solarSystemName = null;

    public ?string $structureName = null;

    public string $kind;

    public string $source;

    public string $exitAt;

    public ?string $note = null;

    public string $createdAt;
}
