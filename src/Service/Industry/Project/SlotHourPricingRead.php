<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Industry\Application\SlotHourPricing;

final readonly class SlotHourPricingRead
{
    public const string UNAVAILABLE_UNKNOWN = 'isk_per_hour_unknown';
    public const string UNAVAILABLE_NOT_POSITIVE = 'isk_per_hour_not_positive';

    private function __construct(
        public ?SlotHourPricing $pricing,
        public ?string $unavailableReason,
    ) {
    }

    public static function disabled(): self
    {
        return new self(null, null);
    }

    public static function of(SlotHourPricing $pricing): self
    {
        return new self($pricing, null);
    }

    public static function unavailable(string $reason): self
    {
        return new self(null, $reason);
    }

    public function valuePerHour(): ?float
    {
        return $this->pricing?->valuePerHour->amount;
    }
}
