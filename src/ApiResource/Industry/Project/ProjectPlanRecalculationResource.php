<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\EmptyInput;
use App\State\Processor\Industry\Project\RecalculateProjectPlanProcessor;

#[ApiResource(
    shortName: 'ProjectPlanRecalculation',
    description: 'Rebuild of the stored plan of a project with the current planner, then match of the jobs to its lines',
    operations: [
        new Post(
            uriTemplate: '/industry/projects/{projectId}/recalculate-plan',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            status: 200,
            input: EmptyInput::class,
            deserialize: false,
            processor: RecalculateProjectPlanProcessor::class,
            openapi: new Model\Operation(
                summary: 'Recalculate the stored plan of the project',
                description: 'Owner only. Rebuilds the stored BOM lines with the current planner, keeping every line that carries a linked job, a purchase or a contribution, then runs the job matching pass. Answers 400 with the reason when the rebuild would drop one of those lines, or when the project is completed or its plan is being computed.',
                tags: ['Group Industry - Plan'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
    normalizationContext: ['skip_null_values' => false],
)]
class ProjectPlanRecalculationResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $projectId;

    #[ApiProperty(required: true)]
    public int $bomLineCount;
}
