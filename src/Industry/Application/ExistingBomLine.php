<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class ExistingBomLine
{
    public function __construct(
        public string $id,
        public string $key,
        public string $typeName,
        public int $runs,
        public int $requiredQuantity,
        public int $fulfilledQuantity,
        public bool $isJob,
        public bool $carriesContribution,
        public bool $hasLinkedWork,
        public int $linkedRuns,
        public ?int $markedRuns,
    ) {
    }
}
