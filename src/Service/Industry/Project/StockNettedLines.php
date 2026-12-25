<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProjectBomLine;
use App\Industry\Domain\Intermediate;
use App\Industry\Domain\Plan;

final readonly class StockNettedLines
{
    private const int NO_DEMAND = 0;

    /**
     * @param array<int, int> $runsByLineObjectId
     * @param array<int, int> $requiredQuantityByLineObjectId
     */
    private function __construct(private array $runsByLineObjectId, private array $requiredQuantityByLineObjectId)
    {
    }

    public static function none(): self
    {
        return new self([], []);
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     */
    public static function of(array $bomLines, Plan $grossPlan, Plan $nettedPlan): self
    {
        $runsByLineObjectId = [];
        $requiredQuantityByLineObjectId = [];

        $componentLinesByTypeId = [];
        foreach ($bomLines as $line) {
            if ($line->isComponentJob()) {
                $componentLinesByTypeId[$line->getTypeId()][] = $line;
            }
        }

        foreach ($componentLinesByTypeId as $typeId => $lines) {
            if (!isset($grossPlan->intermediates[$typeId])) {
                continue;
            }

            $nettedLines = self::nettedComponentLines($lines, $grossPlan->intermediates[$typeId], $nettedPlan->intermediates[$typeId] ?? null);
            foreach ($nettedLines as $lineObjectId => [$runs, $requiredQuantity]) {
                $runsByLineObjectId[$lineObjectId] = $runs;
                $requiredQuantityByLineObjectId[$lineObjectId] = $requiredQuantity;
            }
        }

        foreach ($bomLines as $line) {
            if ($line->isJob() || !isset($grossPlan->leaves[$line->getTypeId()])) {
                continue;
            }

            $reduction = $grossPlan->leaves[$line->getTypeId()]->value - (isset($nettedPlan->leaves[$line->getTypeId()]) ? $nettedPlan->leaves[$line->getTypeId()]->value : self::NO_DEMAND);
            if ($reduction > 0) {
                $requiredQuantityByLineObjectId[spl_object_id($line)] = max(0, $line->getRequiredQuantity() - $reduction);
            }
        }

        return new self($runsByLineObjectId, $requiredQuantityByLineObjectId);
    }

    public function runsOf(IndustryProjectBomLine $line): ?int
    {
        $lineObjectId = spl_object_id($line);

        return \array_key_exists($lineObjectId, $this->runsByLineObjectId) ? $this->runsByLineObjectId[$lineObjectId] : $line->getRuns();
    }

    public function requiredOf(IndustryProjectBomLine $line): int
    {
        $lineObjectId = spl_object_id($line);

        return \array_key_exists($lineObjectId, $this->requiredQuantityByLineObjectId) ? $this->requiredQuantityByLineObjectId[$lineObjectId] : $line->getRequiredQuantity();
    }

    /**
     * @param list<IndustryProjectBomLine> $lines
     *
     * @return array<int, array{int, int}> runs and required quantity by line object id, empty when nothing changes
     */
    private static function nettedComponentLines(array $lines, Intermediate $gross, ?Intermediate $netted): array
    {
        $grossRuns = $gross->totalRuns();
        $nettedRuns = null === $netted ? self::NO_DEMAND : $netted->totalRuns();
        $nettedConsumedStock = null === $netted ? self::NO_DEMAND : $netted->consumedStock->value;
        $reduction = max(0, $grossRuns - $nettedRuns);
        if (0 === $reduction && $nettedConsumedStock === $gross->consumedStock->value) {
            return [];
        }

        usort($lines, static fn (IndustryProjectBomLine $left, IndustryProjectBomLine $right): int => [self::runsOfPersisted($left), $left->getId()->toRfc4122()] <=> [self::runsOfPersisted($right), $right->getId()->toRfc4122()]);

        $nettedRunsByLineObjectId = [];
        $largestLine = null;
        foreach ($lines as $line) {
            $persistedRuns = self::runsOfPersisted($line);
            $takenFromLine = min($reduction, max(0, $persistedRuns - self::launchedRunsOf($line)));
            $reduction -= $takenFromLine;
            $nettedRunsByLineObjectId[spl_object_id($line)] = $persistedRuns - $takenFromLine;
            if (null === $largestLine || $nettedRunsByLineObjectId[spl_object_id($line)] > $nettedRunsByLineObjectId[spl_object_id($largestLine)]) {
                $largestLine = $line;
            }
        }

        if (0 === $grossRuns && [] !== array_filter($nettedRunsByLineObjectId)) {
            return [];
        }

        $unitsPerRun = 0 === $grossRuns ? 0 : intdiv($gross->quantityProduced->value, $grossRuns);
        $nettedLines = [];
        foreach ($lines as $line) {
            $lineObjectId = spl_object_id($line);
            $consumedStock = $line === $largestLine ? $nettedConsumedStock : 0;
            $nettedLines[$lineObjectId] = [$nettedRunsByLineObjectId[$lineObjectId], $nettedRunsByLineObjectId[$lineObjectId] * $unitsPerRun + $consumedStock];
        }

        return $nettedLines;
    }

    private static function runsOfPersisted(IndustryProjectBomLine $line): int
    {
        return $line->getRuns() ?? throw new \UnexpectedValueException(\sprintf('Job line %s has no runs.', $line->getId()->toRfc4122()));
    }

    private static function launchedRunsOf(IndustryProjectBomLine $line): int
    {
        $launchedRuns = 0;
        foreach ($line->getJobMatches() as $jobMatch) {
            if (!\in_array($jobMatch->getStatus(), CachedIndustryJob::STATUSES_WITHOUT_OUTPUT, true)) {
                $launchedRuns += $jobMatch->getRuns();
            }
        }

        return $launchedRuns;
    }
}
