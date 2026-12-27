<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProjectBomLine;

final readonly class StartedJobConsumption
{
    /**
     * @param array<int, int>   $consumedByTypeId
     * @param list<string>      $unknownLineNames
     * @param array<int, true>  $unknownTypeIds
     */
    private function __construct(
        private array $consumedByTypeId,
        private bool $everyTypeUnknown,
        private array $unknownTypeIds = [],
        private array $unknownLineNames = [],
    ) {
    }

    public static function none(): self
    {
        return new self([], false);
    }

    public static function unknown(): self
    {
        return new self([], true);
    }

    /**
     * @param array<\App\Entity\IndustryProjectBomLine> $jobLines
     * @param array<string, array<int, int>>|null      $jobMaterialNeeds
     * @param array<string, list<int>>                 $materialTypeIdsByUnderivableLineId
     */
    public static function of(array $jobLines, ?array $jobMaterialNeeds, array $materialTypeIdsByUnderivableLineId = []): self
    {
        $consumedByTypeId = [];
        $unknownTypeIds = [];
        $unknownLineNames = [];
        $everyTypeUnknown = false;
        foreach ($jobLines as $line) {
            $lineId = $line->getId()->toRfc4122();
            $lineConsumption = self::ofLine($line, $jobMaterialNeeds[$lineId] ?? null);
            if (null === $lineConsumption) {
                $unknownLineNames[] = $line->getTypeName();
                $everyTypeUnknown = $everyTypeUnknown || !isset($materialTypeIdsByUnderivableLineId[$lineId]);
                foreach ($materialTypeIdsByUnderivableLineId[$lineId] ?? [] as $typeId) {
                    $unknownTypeIds[$typeId] = true;
                }
                continue;
            }

            foreach ($lineConsumption as $typeId => $quantity) {
                $consumedByTypeId[$typeId] = ($consumedByTypeId[$typeId] ?? 0) + $quantity;
            }
        }

        return new self($consumedByTypeId, $everyTypeUnknown, $unknownTypeIds, $unknownLineNames);
    }

    public static function hasStartedRuns(IndustryProjectBomLine $line): bool
    {
        return self::startedRunsOf($line) > 0;
    }

    /**
     * @param array<int, int>|null $lineNeeds
     *
     * @return array<int, int>|null
     */
    public static function ofLine(IndustryProjectBomLine $line, ?array $lineNeeds): ?array
    {
        $startedRuns = self::startedRunsOf($line);
        if (0 === $startedRuns) {
            return [];
        }

        $lineRuns = $line->getRuns() ?? throw new \UnexpectedValueException(\sprintf('Job line %s has no runs.', $line->getId()->toRfc4122()));
        if (0 === $lineRuns) {
            return [];
        }

        if (null === $lineNeeds) {
            return null;
        }

        $consumedByTypeId = [];
        foreach ($lineNeeds as $typeId => $neededQuantity) {
            $consumedByTypeId[$typeId] = intdiv($neededQuantity * min($startedRuns, $lineRuns), $lineRuns);
        }

        return $consumedByTypeId;
    }

    private static function startedRunsOf(IndustryProjectBomLine $line): int
    {
        $startedRuns = 0;
        foreach ($line->getJobMatches() as $jobMatch) {
            if (!\in_array($jobMatch->getStatus(), CachedIndustryJob::STATUSES_WITHOUT_OUTPUT, true)) {
                $startedRuns += $jobMatch->getRuns();
            }
        }

        return $startedRuns;
    }

    public function isUnknown(): bool
    {
        return $this->everyTypeUnknown || [] !== $this->unknownLineNames;
    }

    public function isUnknownFor(int $typeId): bool
    {
        return $this->everyTypeUnknown || isset($this->unknownTypeIds[$typeId]);
    }

    /**
     * @return list<string>
     */
    public function unknownLineNames(): array
    {
        return $this->unknownLineNames;
    }

    /**
     * @return array<int, int>
     */
    public function quantitiesByTypeId(): array
    {
        if ($this->isUnknown()) {
            throw new \LogicException('The consumption of the started jobs is unknown.');
        }

        return $this->consumedByTypeId;
    }

    public function consumedOf(int $typeId): int
    {
        if ($this->isUnknownFor($typeId)) {
            throw new \LogicException('The consumption of the started jobs is unknown.');
        }

        return $this->consumedByTypeId[$typeId] ?? 0;
    }
}
