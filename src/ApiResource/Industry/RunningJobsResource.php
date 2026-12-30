<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\RunningJobsProvider;

#[ApiResource(
    shortName: 'RunningJobs',
    description: 'Running industry jobs and slot counts of the characters of the user, without plans nor stock',
    operations: [
        new Get(
            uriTemplate: '/industry/running-jobs',
            provider: RunningJobsProvider::class,
            openapi: new Model\Operation(summary: 'Get the running jobs and slot counts', description: 'Returns the slot counts of each character and the running jobs ending first, without free slot suggestions', tags: ['Industry - Slots']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class RunningJobsResource
{
    /** @var list<array<string, mixed>> */
    #[ApiProperty(required: true, schema: SlotSchema::RUNNING_CHARACTERS)]
    public array $characters = [];

    /** @var list<array<string, mixed>> */
    #[ApiProperty(required: true, schema: SlotSchema::TIMELINE)]
    public array $timeline = [];
}
