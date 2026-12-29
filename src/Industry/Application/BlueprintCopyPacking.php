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
        $indexes = array_keys($runsByJobLine);
        usort($indexes, static fn (int $a, int $b): int => $runsByJobLine[$b] <=> $runsByJobLine[$a]);

        $copies = [];
        foreach ($indexes as $jobIndex) {
            $runs = $runsByJobLine[$jobIndex];
            $fittingCopyIndex = null;
            foreach ($copies as $copyIndex => $copy) {
                if ($copy['runs'] + $runs <= $maxRuns) {
                    $fittingCopyIndex = $copyIndex;
                    break;
                }
            }
            if (null === $fittingCopyIndex) {
                $copies[] = ['runs' => $runs, 'firstIndex' => $jobIndex];
                continue;
            }
            $copies[$fittingCopyIndex] = ['runs' => $copies[$fittingCopyIndex]['runs'] + $runs, 'firstIndex' => $copies[$fittingCopyIndex]['firstIndex']];
        }

        return $copies;
    }
}
