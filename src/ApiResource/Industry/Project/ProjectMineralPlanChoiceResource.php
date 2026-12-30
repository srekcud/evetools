<?php

declare(strict_types=1);

namespace App\ApiResource\Industry\Project;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\Project\ChooseMineralPlanInput;
use App\State\Processor\Industry\Project\ChooseMineralPlanProcessor;

#[ApiResource(
    shortName: 'ProjectMineralPlanChoice',
    description: 'Plan chosen to buy the mineral basket of a project: minerals or compressed ore to reprocess',
    operations: [
        new Post(
            uriTemplate: '/industry/projects/{projectId}/mineral-plan',
            uriVariables: [
                'projectId' => new Link(fromClass: IndustryProjectResource::class),
            ],
            status: 200,
            processor: ChooseMineralPlanProcessor::class,
            input: ChooseMineralPlanInput::class,
            openapi: new Model\Operation(
                summary: 'Choose the plan of the mineral basket',
                description: 'Stores minerals or ore_mix as the plan used to buy the minerals of the project, replacing the previous choice',
                tags: ['Group Industry - Material sourcing'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class ProjectMineralPlanChoiceResource
{
    #[ApiProperty(required: true, identifier: true)]
    public string $id;

    #[ApiProperty(required: true, schema: ProjectOperationSchema::MINERAL_PLAN)]
    public string $plan;
}
