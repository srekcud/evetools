<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

final readonly class RemainingCost
{
    /**
     * @param list<UndeclaredConsumptionLine> $undeclaredConsumption
     */
    public function __construct(
        public ?float $total,
        public int $unknownLineCount,
        public array $undeclaredConsumption = [],
    ) {
    }

    public function undeclaredConsumptionValue(): ?float
    {
        $value = 0.0;
        foreach ($this->undeclaredConsumption as $line) {
            if (null === $line->value) {
                return null;
            }
            $value += $line->value;
        }

        return $value;
    }
}
