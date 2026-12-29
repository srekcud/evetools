<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class BlueprintCopyPacking
{
    /**
     * @param list<int> $runsByJobLine
     *
     * @return list<array{runs: int, firstIndex: int}>
     */
    public function pack(array $runsByJobLine, int $maxRuns): array
    {
        return [];
    }
}
