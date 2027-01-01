<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class SlotHourSkills
{
    public function __construct(
        public ?int $industry,
        public ?int $advancedIndustry,
        public ?int $reactions,
    ) {
    }
}
