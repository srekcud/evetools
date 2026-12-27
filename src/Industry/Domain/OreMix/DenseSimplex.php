<?php

declare(strict_types=1);

namespace App\Industry\Domain\OreMix;

final class DenseSimplex
{
    private const float EPSILON = 1e-9;
    private const int MAX_PIVOTS = 100000;

    /**
     * @param array<int, float>             $objective
     * @param array<int, array<int, float>> $constraints
     * @param array<int, float>             $limits
     *
     * @return array<int, float>|null
     */
    public function maximize(array $objective, array $constraints, array $limits): ?array
    {
        $variableCount = count($objective);
        $constraintCount = count($constraints);

        $rowScales = [];
        foreach ($limits as $index => $limit) {
            if ($limit < 0.0) {
                throw new \InvalidArgumentException(sprintf('Constraint %d has a negative limit.', $index));
            }
            $rowScales[$index] = $limit > 0.0 ? $limit : 1.0;
        }

        $objectiveScale = 1.0;
        foreach ($objective as $coefficient) {
            $objectiveScale = max($objectiveScale, abs($coefficient));
        }

        $tableau = [];
        foreach ($constraints as $index => $coefficients) {
            $row = [];
            foreach ($coefficients as $coefficient) {
                $row[] = $coefficient / $rowScales[$index];
            }
            for ($slack = 0; $slack < $constraintCount; ++$slack) {
                $row[] = $slack === $index ? 1.0 : 0.0;
            }
            $row[] = $limits[$index] / $rowScales[$index];
            $tableau[$index] = $row;
        }

        $objectiveRow = [];
        foreach ($objective as $coefficient) {
            $objectiveRow[] = -$coefficient / $objectiveScale;
        }
        for ($slack = 0; $slack <= $constraintCount; ++$slack) {
            $objectiveRow[] = 0.0;
        }

        $basis = range($variableCount, $variableCount + $constraintCount - 1);
        $columnCount = $variableCount + $constraintCount;

        for ($pivots = 0; $pivots <= self::MAX_PIVOTS; ++$pivots) {
            $entering = $this->enteringColumn($objectiveRow, $columnCount);
            if (null === $entering) {
                return $this->multipliers($objectiveRow, $variableCount, $constraintCount, $rowScales, $objectiveScale);
            }

            $leaving = $this->leavingRow($tableau, $basis, $entering, $columnCount);
            if (null === $leaving) {
                return null;
            }

            $this->pivot($tableau, $objectiveRow, $leaving, $entering);
            $basis[$leaving] = $entering;
        }

        throw new \RuntimeException('The simplex did not converge.');
    }

    /**
     * @param array<int, float> $objectiveRow
     */
    private function enteringColumn(array $objectiveRow, int $columnCount): ?int
    {
        for ($column = 0; $column < $columnCount; ++$column) {
            if ($objectiveRow[$column] < -self::EPSILON) {
                return $column;
            }
        }

        return null;
    }

    /**
     * @param array<int, array<int, float>> $tableau
     * @param array<int, int>               $basis
     */
    private function leavingRow(array $tableau, array $basis, int $entering, int $columnCount): ?int
    {
        $leaving = null;
        $bestRatio = 0.0;
        foreach ($tableau as $index => $row) {
            if ($row[$entering] <= self::EPSILON) {
                continue;
            }
            $ratio = $row[$columnCount] / $row[$entering];
            $isBetter = null === $leaving
                || $ratio < $bestRatio - self::EPSILON
                || (abs($ratio - $bestRatio) <= self::EPSILON && $basis[$index] < $basis[$leaving]);
            if ($isBetter) {
                $leaving = $index;
                $bestRatio = $ratio;
            }
        }

        return $leaving;
    }

    /**
     * @param array<int, array<int, float>> $tableau
     * @param array<int, float>             $objectiveRow
     */
    private function pivot(array &$tableau, array &$objectiveRow, int $leaving, int $entering): void
    {
        $pivotValue = $tableau[$leaving][$entering];
        foreach ($tableau[$leaving] as $column => $value) {
            $tableau[$leaving][$column] = $value / $pivotValue;
        }

        foreach ($tableau as $index => $row) {
            if ($index === $leaving) {
                continue;
            }
            $factor = $row[$entering];
            if (0.0 === $factor) {
                continue;
            }
            foreach ($tableau[$leaving] as $column => $value) {
                $tableau[$index][$column] -= $factor * $value;
            }
        }

        $factor = $objectiveRow[$entering];
        foreach ($tableau[$leaving] as $column => $value) {
            $objectiveRow[$column] -= $factor * $value;
        }
    }

    /**
     * @param array<int, float> $objectiveRow
     * @param array<int, float> $rowScales
     *
     * @return array<int, float>
     */
    private function multipliers(array $objectiveRow, int $variableCount, int $constraintCount, array $rowScales, float $objectiveScale): array
    {
        $multipliers = [];
        for ($index = 0; $index < $constraintCount; ++$index) {
            $multipliers[] = max(0.0, $objectiveRow[$variableCount + $index]) * $objectiveScale / $rowScales[$index];
        }

        return $multipliers;
    }
}
