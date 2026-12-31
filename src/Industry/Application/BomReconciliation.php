<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class BomReconciliation
{
    /**
     * @param list<ExistingBomLine> $existing
     * @param list<PlannedBomLine>  $planned
     */
    public function decide(array $existing, array $planned, bool $refuseToDropWorkedLines, bool $releaseContributedLines = false): BomReconciliationPlan
    {
        $releasesContributedLines = $refuseToDropWorkedLines && $releaseContributedLines;

        $existingByKey = [];
        foreach ($existing as $line) {
            $existingByKey[$line->key][] = $line;
        }
        foreach ($existingByKey as &$existingLines) {
            usort($existingLines, static fn (ExistingBomLine $a, ExistingBomLine $b): int => $b->runs <=> $a->runs
                ?: $b->carriesContribution <=> $a->carriesContribution
                ?: $a->id <=> $b->id);
        }
        unset($existingLines);

        $plannedByKey = [];
        foreach ($planned as $index => $line) {
            $plannedByKey[$line->key][] = $index;
        }
        foreach ($plannedByKey as &$plannedIndexes) {
            usort($plannedIndexes, static fn (int $a, int $b): int => $planned[$b]->runs <=> $planned[$a]->runs);
        }
        unset($plannedIndexes);

        if ($refuseToDropWorkedLines) {
            $this->assertNoWorkedLineIsDropped($existingByKey, $plannedByKey, $releasesContributedLines);
            $this->assertNoLineIsCutBelowItsProgress($existingByKey, $plannedByKey, $planned, $releasesContributedLines);
        }

        $updates = [];
        $additions = [];
        foreach ($plannedByKey as $key => $plannedIndexes) {
            foreach ($plannedIndexes as $rank => $plannedIndex) {
                if (!isset($existingByKey[$key][$rank])) {
                    $additions[] = $plannedIndex;
                    continue;
                }

                $updates[] = ['existingId' => $existingByKey[$key][$rank]->id, 'plannedIndex' => $plannedIndex];
                unset($existingByKey[$key][$rank]);
            }
        }

        $removals = [];
        $releases = [];
        foreach ($existingByKey as $unmatchedLines) {
            foreach ($unmatchedLines as $unmatchedLine) {
                if (!$unmatchedLine->carriesContribution) {
                    $removals[] = $unmatchedLine->id;
                } elseif ($releasesContributedLines && !$unmatchedLine->isJob) {
                    $releases[] = $unmatchedLine->id;
                }
            }
        }

        return new BomReconciliationPlan($updates, $additions, $removals, $releases);
    }

    /**
     * @param array<string, list<ExistingBomLine>> $existingByKey
     * @param array<string, list<int>>             $plannedByKey
     */
    private function assertNoWorkedLineIsDropped(array $existingByKey, array $plannedByKey, bool $releasesContributedLines): void
    {
        foreach ($existingByKey as $key => $existingLines) {
            foreach (\array_slice($existingLines, \count($plannedByKey[$key] ?? [])) as $droppedLine) {
                $isReleased = $releasesContributedLines && !$droppedLine->isJob && !$droppedLine->hasLinkedWork;
                if ($droppedLine->hasLinkedWork || ($droppedLine->carriesContribution && !$isReleased)) {
                    throw new \RuntimeException(\sprintf('The line "%s" carries a linked job, a purchase or a contribution and cannot be removed from the plan.', $droppedLine->typeName));
                }
            }
        }
    }

    /**
     * @param array<string, list<ExistingBomLine>> $existingByKey
     * @param array<string, list<int>>             $plannedByKey
     * @param list<PlannedBomLine>                 $planned
     */
    private function assertNoLineIsCutBelowItsProgress(array $existingByKey, array $plannedByKey, array $planned, bool $releasesContributedLines): void
    {
        foreach ($plannedByKey as $key => $plannedIndexes) {
            foreach ($plannedIndexes as $rank => $plannedIndex) {
                $existingLine = $existingByKey[$key][$rank] ?? null;
                if (null === $existingLine) {
                    continue;
                }
                $plannedLine = $planned[$plannedIndex];

                $excessIsSurplus = $releasesContributedLines && $existingLine->carriesContribution;
                if (!$existingLine->isJob && !$excessIsSurplus && $existingLine->fulfilledQuantity > $plannedLine->requiredQuantity) {
                    throw new \RuntimeException(\sprintf('The line "%s" has already received %d, more than the %d the plan now needs.', $existingLine->typeName, $existingLine->fulfilledQuantity, $plannedLine->requiredQuantity));
                }

                if ($existingLine->isJob && $existingLine->linkedRuns > $plannedLine->runs) {
                    throw new \RuntimeException(\sprintf('The line "%s" has %d runs linked to ESI jobs, more than the %d the plan now needs.', $existingLine->typeName, $existingLine->linkedRuns, $plannedLine->runs));
                }

                if ($existingLine->isJob && null !== $existingLine->markedRuns && $existingLine->markedRuns > $plannedLine->runs) {
                    throw new \RuntimeException(\sprintf('The line "%s" has %d runs marked, more than the %d the plan now needs.', $existingLine->typeName, $existingLine->markedRuns, $plannedLine->runs));
                }
            }
        }
    }
}
