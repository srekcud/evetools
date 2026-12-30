<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\Project\ProjectContainerReadingsProvider;

#[ApiResource(
    shortName: 'ProjectContainerReading',
    description: 'What a project container holds at its station, or why it cannot be read',
    operations: [
        new GetCollection(
            uriTemplate: '/industry/projects/{projectId}/container-readings',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            provider: ProjectContainerReadingsProvider::class,
            paginationEnabled: false,
            openapi: new Model\Operation(
                summary: 'Read the project containers station by station',
                description: 'Returns one reading per project container: its contents at its station, or an unknown status with the reason, never a zero',
                tags: ['Group Industry - Containers'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProjectContainerReadingResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $containerId = '';

    #[ApiProperty(required: true)]
    public string $containerName = '';

    #[ApiProperty(required: true)]
    public ?int $locationId = null;

    #[ApiProperty(required: true, schema: ProjectOperationSchema::CONTAINER_READING_STATUS)]
    public string $status = '';

    #[ApiProperty(required: true)]
    public ?string $unknownReason = null;

    /**
     * @var list<array{typeId: int, typeName: ?string, quantity: int}>|null
     */
    #[ApiProperty(required: true, schema: ProjectOperationSchema::CONTAINER_ITEMS)]
    public ?array $items = null;

    #[ApiProperty(required: true)]
    public ?\DateTimeImmutable $assetsSyncedAt = null;
}
