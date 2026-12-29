<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Industry\SlotTrackerProvider;

#[ApiResource(
    shortName: 'SlotTracker',
    description: 'Industry slot usage across all characters',
    operations: [
        new Get(
            uriTemplate: '/industry/slots',
            provider: SlotTrackerProvider::class,
            openapi: new Model\Operation(summary: 'Get slot tracker data', description: 'Returns slot usage, jobs, and timeline for all characters', tags: ['Industry - Slots']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
    paginationEnabled: false,
)]
class SlotTrackerResource
{
    /** @var array<string, array{used: int, max: int, percent: float}> */
    #[ApiProperty(required: true, schema: SlotSchema::GLOBAL_KPIS)]
    public array $globalKpis = [];

    /** @var list<array<string, mixed>> */
    #[ApiProperty(required: true, schema: SlotSchema::CHARACTERS)]
    public array $characters = [];

    /** @var list<array<string, mixed>> */
    #[ApiProperty(required: true, schema: SlotSchema::TIMELINE)]
    public array $timeline = [];

    #[ApiProperty(required: true)]
    public bool $skillsMayBeStale = false;

    #[ApiProperty(required: true)]
    public int $unknownSkillsCharacterCount = 0;

    #[ApiProperty(required: true)]
    public ?string $jobsSyncedAt = null;

    #[ApiProperty(required: true)]
    public int $jobsSyncIntervalSeconds;

    #[ApiProperty(required: true, schema: ['type' => ['string', 'null'], 'enum' => ['ok', 'stale', 'never_synced', null]])]
    public ?string $assetsReadState = null;

    #[ApiProperty(required: true)]
    public int $assetsStaleAfterHours;
}
