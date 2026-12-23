<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\Project\SaveProjectSetupInput;
use App\State\Processor\Industry\Project\SaveProjectSetupProcessor;

#[ApiResource(
    shortName: 'ProjectSetup',
    description: 'Stations, blacklist and material markets of a project saved in one call, with a single rebuild of the bill of materials',
    operations: [
        new Post(
            uriTemplate: '/industry/projects/{projectId}/setup',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            status: 200,
            processor: SaveProjectSetupProcessor::class,
            input: SaveProjectSetupInput::class,
            openapi: new Model\Operation(
                summary: 'Save the setup of a project',
                description: 'Sets the work stations, the blacklisted types and the market of the material lines in one transaction, rebuilding the bill of materials at most once',
                tags: ['Group Industry - Setup'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProjectSetupResource
{
    #[ApiProperty(identifier: true)]
    public string $id;

    public bool $bomRebuilt;

    public int $marketsApplied;
}
