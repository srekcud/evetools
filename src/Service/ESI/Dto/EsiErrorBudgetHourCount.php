<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class EsiErrorBudgetHourCount
{
    public function __construct(
        public string $hour,
        public ?int $limited420,
        public ?int $limited429,
    ) {
    }
}
