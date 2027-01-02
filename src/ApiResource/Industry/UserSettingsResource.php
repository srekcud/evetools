<?php

declare(strict_types=1);

namespace App\ApiResource\Industry;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Industry\UpdateUserSettingsInput;
use App\Constant\EveConstants;
use App\Entity\IndustryUserSettings;
use App\State\Processor\Industry\UpdateUserSettingsProcessor;
use App\State\Provider\Industry\UserSettingsProvider;
use App\Industry\Domain\RawMaterialSafetyMargin;

#[ApiResource(
    shortName: 'IndustryUserSettings',
    description: 'Industry user settings (favorite systems)',
    operations: [
        new Get(
            uriTemplate: '/industry/settings',
            provider: UserSettingsProvider::class,
            openapi: new Model\Operation(summary: 'Get industry settings', description: 'Returns industry user settings including favorite systems', tags: ['Industry - Configuration']),
        ),
        new Patch(
            uriTemplate: '/industry/settings',
            provider: UserSettingsProvider::class,
            processor: UpdateUserSettingsProcessor::class,
            input: UpdateUserSettingsInput::class,
            openapi: new Model\Operation(summary: 'Update industry settings', description: 'Updates industry user settings', tags: ['Industry - Configuration']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class UserSettingsResource
{
    #[ApiProperty(required: true)]
    public ?int $favoriteManufacturingSystemId = null;

    #[ApiProperty(required: true)]
    public ?string $favoriteManufacturingSystemName = null;

    #[ApiProperty(required: true)]
    public ?int $favoriteReactionSystemId = null;

    #[ApiProperty(required: true)]
    public ?string $favoriteReactionSystemName = null;

    #[ApiProperty(required: true)]
    public float $exportCostPerM3 = EveConstants::DEFAULT_EXPORT_COST_PER_M3;

    #[ApiProperty(required: true)]
    public int $courierHubSolarSystemId = EveConstants::DEFAULT_COURIER_HUB_SOLAR_SYSTEM_ID;

    #[ApiProperty(required: true)]
    public ?string $courierHubSolarSystemName = null;

    #[ApiProperty(required: true)]
    public float $jumpBridgeCostPerM3 = EveConstants::DEFAULT_JUMP_BRIDGE_COST_PER_M3;

    #[ApiProperty(required: true)]
    public float $maxJobDurationDays = IndustryUserSettings::DEFAULT_MAX_JOB_DURATION_DAYS;

    #[ApiProperty(required: true)]
    public int $rawMaterialSafetyMarginPercent = RawMaterialSafetyMargin::MINIMUM_PERCENT;
}
