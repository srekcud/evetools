<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class EsiErrorBudgetFamilyCount
{
    public function __construct(
        public string $family,
        public int $limited420,
        public int $limited429,
    ) {
    }
}
