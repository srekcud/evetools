<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Project\ContainerVerificationProvider;

#[ApiResource(
    shortName: 'ProjectContainerVerification',
    description: 'Container verification results for a group industry project',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/projects/{projectId}/container-verification',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ContainerVerificationProvider::class,
            openapi: new Model\Operation(
                summary: 'Verify container contents',
                description: 'Compares BOM material requirements against corp container contents',
                tags: ['Group Industry - Container'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
    normalizationContext: ['skip_null_values' => false],
)]
class ProjectContainerVerificationResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $bomItemId;

    #[ApiProperty(required: true)]
    public int $typeId;

    #[ApiProperty(required: true)]
    public string $typeName;

    #[ApiProperty(required: true)]
    public int $requiredQuantity;

    /** Quantity found in the corp container(s) */
    #[ApiProperty(required: true)]
    public ?int $containerQuantity;

    #[ApiProperty(required: true)]
    public ?int $consumedQuantity = null;

    #[ApiProperty(required: true, schema: ProjectOperationSchema::CONTAINER_VERIFICATION_STATUS)]
    public string $status;

    #[ApiProperty(required: true)]
    public ?string $unknownReason = null;

    /** @var list<string> */
    #[ApiProperty(required: true, schema: ProjectOperationSchema::STRINGS)]
    public array $unknownLineNames = [];

    #[ApiProperty(required: true)]
    public ?\DateTimeImmutable $assetsSyncedAt = null;

    /** @var list<string> Declared container names without any visible container */
    #[ApiProperty(required: true, schema: ProjectOperationSchema::STRINGS)]
    public array $missingContainerNames = [];

    /** @var list<array{locationId: ?int, stationName: ?string, quantity: int}>|null Where the quantity is held, station by station; null when it cannot be read */
    #[ApiProperty(required: true, schema: ProjectOperationSchema::STOCK_STATIONS)]
    public ?array $stockStations = null;
}
