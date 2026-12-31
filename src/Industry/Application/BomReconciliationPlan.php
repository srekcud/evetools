<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class BomReconciliationPlan
{
    /**
     * @param list<array{existingId: string, plannedIndex: int}> $updates
     * @param list<int>                                          $additions
     * @param list<string>                                       $removals
     * @param list<string>                                       $releases
     */
    public function __construct(
        public array $updates,
        public array $additions,
        public array $removals,
        public array $releases = [],
    ) {
    }
}
