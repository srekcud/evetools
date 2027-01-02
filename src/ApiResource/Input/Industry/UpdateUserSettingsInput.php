<?php

declare(strict_types=1);

namespace App\ApiResource\Input\Industry;

use App\Entity\IndustryUserSettings;
use Symfony\Component\Validator\Constraints as Assert;

class UpdateUserSettingsInput
{
    private const int MAXIMUM_SOLAR_SYSTEM_ID = 2_147_483_647;

    public ?int $favoriteManufacturingSystemId = null;

    public ?int $favoriteReactionSystemId = null;

    #[Assert\PositiveOrZero]
    public ?float $exportCostPerM3 = null;

    #[Assert\Positive]
    #[Assert\LessThanOrEqual(self::MAXIMUM_SOLAR_SYSTEM_ID)]
    public ?int $courierHubSolarSystemId = null;

    #[Assert\PositiveOrZero]
    public ?float $jumpBridgeCostPerM3 = null;

    #[Assert\GreaterThanOrEqual(IndustryUserSettings::MINIMUM_MAX_JOB_DURATION_DAYS)]
    #[Assert\LessThanOrEqual(IndustryUserSettings::MAXIMUM_MAX_JOB_DURATION_DAYS)]
    public ?float $maxJobDurationDays = null;

    #[Assert\Range(min: IndustryUserSettings::MINIMUM_RAW_MATERIAL_SAFETY_MARGIN_PERCENT, max: IndustryUserSettings::MAXIMUM_RAW_MATERIAL_SAFETY_MARGIN_PERCENT)]
    public ?int $rawMaterialSafetyMarginPercent = null;
}
