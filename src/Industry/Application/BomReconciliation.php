<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class BomReconciliation
{
    /**
     * @param list<ExistingBomLine> $existing
     * @param list<PlannedBomLine>  $planned
     */
    public function decide(array $existing, array $planned, bool $refuseToDropWorkedLines): BomReconciliationPlan
    {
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
            $this->assertNoWorkedLineIsDropped($existingByKey, $plannedByKey);
            $this->assertNoLineIsCutBelowItsProgress($existingByKey, $plannedByKey, $planned);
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
        foreach ($existingByKey as $unmatchedLines) {
            foreach ($unmatchedLines as $unmatchedLine) {
                if (!$unmatchedLine->carriesContribution) {
                    $removals[] = $unmatchedLine->id;
                }
            }
        }

        return new BomReconciliationPlan($updates, $additions, $removals);
    }

    /**
     * @param array<string, list<ExistingBomLine>> $existingByKey
     * @param array<string, list<int>>             $plannedByKey
     */
    private function assertNoWorkedLineIsDropped(array $existingByKey, array $plannedByKey): void
    {
        foreach ($existingByKey as $key => $existingLines) {
            foreach (\array_slice($existingLines, \count($plannedByKey[$key] ?? [])) as $droppedLine) {
                if ($droppedLine->hasLinkedWork || $droppedLine->carriesContribution) {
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
    private function assertNoLineIsCutBelowItsProgress(array $existingByKey, array $plannedByKey, array $planned): void
    {
        foreach ($plannedByKey as $key => $plannedIndexes) {
            foreach ($plannedIndexes as $rank => $plannedIndex) {
                $existingLine = $existingByKey[$key][$rank] ?? null;
                if (null === $existingLine) {
                    continue;
                }
                $plannedLine = $planned[$plannedIndex];

                if (!$existingLine->isJob && $existingLine->fulfilledQuantity > $plannedLine->requiredQuantity) {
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
