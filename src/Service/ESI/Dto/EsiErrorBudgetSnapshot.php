<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class EsiErrorBudgetSnapshot
{
    /**
     * @param list<EsiErrorBudgetFamilyCount> $byFamily
     * @param list<EsiErrorBudgetHourCount> $hourly
     */
    public function __construct(
        public ?int $remain,
        public ?int $resetSeconds,
        public ?string $observedAt,
        public ?string $windowEndsAt,
        public string $level,
        public ?int $limited420,
        public ?int $limited429,
        public int $hoursNotRead,
        public array $byFamily,
        public array $hourly,
    ) {
    }
}
