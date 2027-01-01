<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Isk;

final readonly class SlotHourPricing
{
    public function __construct(
        public Isk $valuePerHour,
        public SlotHourSkills $skills,
    ) {
    }
}
