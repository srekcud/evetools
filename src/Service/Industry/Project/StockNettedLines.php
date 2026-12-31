<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProjectBomLine;
use App\Industry\Application\PlannedProduction;
use App\Industry\Domain\Intermediate;
use App\Industry\Domain\Plan;

final readonly class StockNettedLines
{
    private const int NO_RUNS = 0;
    private const int NO_QUANTITY = 0;

    /**
     * @param array<string, int> $runsByLineId
     * @param array<string, int> $requiredQuantityByLineId
     */
    public function __construct(private array $runsByLineId = [], private array $requiredQuantityByLineId = [], private ?PlannedProduction $nettedProduction = null)
    {
    }

    public static function none(): self
    {
        return new self();
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     */
    public static function of(array $bomLines, Plan $grossPlan, Plan $nettedPlan): self
    {
        $runsByLineId = [];
        $requiredQuantityByLineId = [];

        $componentLinesByTypeId = [];
        foreach ($bomLines as $line) {
            if ($line->isComponentJob()) {
                $componentLinesByTypeId[$line->getTypeId()][] = $line;
            }
        }

        foreach ($componentLinesByTypeId as $typeId => $lines) {
            $persistedRunsByLineId = self::persistedRunsByLineId($lines);
            if (!isset($grossPlan->intermediates[$typeId]) || null === $persistedRunsByLineId) {
                continue;
            }

            $nettedLines = self::nettedComponentLines($lines, $persistedRunsByLineId, $grossPlan->intermediates[$typeId], $nettedPlan->intermediates[$typeId] ?? null);
            foreach ($nettedLines as $lineId => [$runs, $requiredQuantity]) {
                $runsByLineId[$lineId] = $runs;
                $requiredQuantityByLineId[$lineId] = $requiredQuantity;
            }
        }

        foreach ($bomLines as $line) {
            if ($line->isJob() || !isset($grossPlan->leaves[$line->getTypeId()])) {
                continue;
            }

            $reduction = $grossPlan->leaves[$line->getTypeId()]->value - (isset($nettedPlan->leaves[$line->getTypeId()]) ? $nettedPlan->leaves[$line->getTypeId()]->value : self::NO_QUANTITY);
            if ($reduction > 0) {
                $requiredQuantityByLineId[self::idOf($line)] = max(0, $line->getRequiredQuantity() - $reduction);
            }
        }

        return new self($runsByLineId, $requiredQuantityByLineId);
    }

    public function withNettedProduction(PlannedProduction $nettedProduction): self
    {
        return new self($this->runsByLineId, $this->requiredQuantityByLineId, $nettedProduction);
    }

    public function nettedProduction(): ?PlannedProduction
    {
        return $this->nettedProduction;
    }

    public function runsOf(IndustryProjectBomLine $line): ?int
    {
        $lineId = self::idOf($line);

        return \array_key_exists($lineId, $this->runsByLineId) ? $this->runsByLineId[$lineId] : $line->getRuns();
    }

    public function requiredOf(IndustryProjectBomLine $line): int
    {
        $lineId = self::idOf($line);

        return \array_key_exists($lineId, $this->requiredQuantityByLineId) ? $this->requiredQuantityByLineId[$lineId] : $line->getRequiredQuantity();
    }

    /**
     * @param list<IndustryProjectBomLine> $lines
     *
     * @return array<string, int>|null
     */
    private static function persistedRunsByLineId(array $lines): ?array
    {
        $persistedRunsByLineId = [];
        foreach ($lines as $line) {
            $runs = $line->getRuns();
            if (null === $runs) {
                return null;
            }
            $persistedRunsByLineId[self::idOf($line)] = $runs;
        }

        return $persistedRunsByLineId;
    }

    /**
     * @param list<IndustryProjectBomLine> $lines
     * @param array<string, int>           $persistedRunsByLineId
     *
     * @return array<string, array{int, int}>
     */
    private static function nettedComponentLines(array $lines, array $persistedRunsByLineId, Intermediate $gross, ?Intermediate $netted): array
    {
        $grossRuns = $gross->totalRuns();
        $nettedRuns = null === $netted ? self::NO_RUNS : $netted->totalRuns();
        $nettedConsumedStock = null === $netted ? self::NO_QUANTITY : $netted->consumedStock->value;
        $reduction = max(0, $grossRuns - $nettedRuns);
        if (0 === $reduction && $nettedConsumedStock === $gross->consumedStock->value) {
            return [];
        }

        usort($lines, static fn (IndustryProjectBomLine $left, IndustryProjectBomLine $right): int => [$persistedRunsByLineId[self::idOf($left)], self::idOf($left)] <=> [$persistedRunsByLineId[self::idOf($right)], self::idOf($right)]);

        $nettedRunsByLineId = [];
        $largestLineId = null;
        foreach ($lines as $line) {
            $lineId = self::idOf($line);
            $takenFromLine = min($reduction, max(0, $persistedRunsByLineId[$lineId] - self::launchedRunsOf($line)));
            $reduction -= $takenFromLine;
            $nettedRunsByLineId[$lineId] = $persistedRunsByLineId[$lineId] - $takenFromLine;
            if (null === $largestLineId || $nettedRunsByLineId[$lineId] > $nettedRunsByLineId[$largestLineId]) {
                $largestLineId = $lineId;
            }
        }

        if (self::persistedRunsContradictAnEmptyGrossPlan($grossRuns, $nettedRunsByLineId)) {
            return [];
        }

        $unitsPerRun = $gross->unitsPerRun();
        $nettedLines = [];
        foreach ($nettedRunsByLineId as $lineId => $lineNettedRuns) {
            $consumedStock = $lineId === $largestLineId ? $nettedConsumedStock : self::NO_QUANTITY;
            $nettedLines[$lineId] = [$lineNettedRuns, $lineNettedRuns * $unitsPerRun + $consumedStock];
        }

        return $nettedLines;
    }

    /**
     * @param array<string, int> $nettedRunsByLineId
     */
    private static function persistedRunsContradictAnEmptyGrossPlan(int $grossRuns, array $nettedRunsByLineId): bool
    {
        return self::NO_RUNS === $grossRuns && [] !== array_filter($nettedRunsByLineId);
    }

    private static function idOf(IndustryProjectBomLine $line): string
    {
        return $line->getId()->toRfc4122();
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
