<?php

declare(strict_types=1);

namespace App\Service\Industry\Stock;

final readonly class IncomingStock
{
    /**
     * @param array<int, int> $runningJobUnits output of the running jobs, by type id
     * @param array<int, int> $sellOrderUnits units of the open sell orders, by type id
     * @param list<string> $charactersToReconnect characters whose sell orders cannot be read
     */
    public function __construct(
        public bool $runningJobsCounted,
        public bool $sellOrdersCounted,
        private array $runningJobUnits,
        private array $sellOrderUnits,
        public array $charactersToReconnect,
        public int $jobsWithUnknownOutput,
    ) {
    }

    public static function none(): self
    {
        return new self(false, false, [], [], [], 0);
    }

    /**
     * @return list<int>
     */
    public function typeIds(): array
    {
        return array_values(array_unique([...array_keys($this->runningJobUnits), ...array_keys($this->sellOrderUnits)]));
    }

    public function inProductionOf(int $typeId): int
    {
        return $this->runningJobUnits[$typeId] ?? 0;
    }

    public function onSaleOf(int $typeId): int
    {
        return $this->sellOrderUnits[$typeId] ?? 0;
    }

    public function unitsOf(int $typeId): int
    {
        return $this->inProductionOf($typeId) + $this->onSaleOf($typeId);
    }
}
