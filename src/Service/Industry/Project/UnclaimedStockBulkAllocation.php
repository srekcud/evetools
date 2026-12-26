<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProjectContribution;

final readonly class UnclaimedStockBulkAllocation
{
    /**
     * @param list<IndustryProjectContribution> $contributions
     * @param list<UnclaimedStockLine> $skippedLines
     */
    public function __construct(
        public array $contributions,
        public array $skippedLines,
    ) {
    }
}
