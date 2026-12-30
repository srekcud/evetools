<?php

declare(strict_types=1);

namespace App\Service\Demo;

final readonly class DemoIndustrySeeded
{
    public const float PLAUSIBLE_MARGIN_MIN_PERCENT = 10.0;
    public const float PLAUSIBLE_MARGIN_MAX_PERCENT = 30.0;

    public function __construct(
        public ?float $completedProjectMarginPercent,
    ) {
    }

    public function hasPlausibleCompletedMargin(): bool
    {
        return $this->completedProjectMarginPercent !== null
            && $this->completedProjectMarginPercent >= self::PLAUSIBLE_MARGIN_MIN_PERCENT
            && $this->completedProjectMarginPercent <= self::PLAUSIBLE_MARGIN_MAX_PERCENT;
    }
}
