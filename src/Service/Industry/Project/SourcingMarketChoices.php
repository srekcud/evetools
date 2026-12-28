<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Enum\SourcingMarket;

final class SourcingMarketChoices
{
    /**
     * @param iterable<IndustryProjectBomLine> $materialLines
     * @param array<int|string, string> $markets
     *
     * @throws \RuntimeException when no material line buys a type: nothing is changed
     */
    public static function apply(iterable $materialLines, array $markets): int
    {
        $materialLinesByType = [];
        foreach ($materialLines as $line) {
            $materialLinesByType[$line->getTypeId()][] = $line;
        }

        $toApply = [];
        foreach ($markets as $typeId => $market) {
            $lines = $materialLinesByType[(int) $typeId] ?? throw new \RuntimeException(\sprintf('No material line of the project buys the type %d', $typeId));
            foreach ($lines as $line) {
                $toApply[] = [$line, SourcingMarket::from($market)];
            }
        }

        foreach ($toApply as [$line, $market]) {
            $line->setSourcingMarket($market);
        }

        return \count($toApply);
    }
}
