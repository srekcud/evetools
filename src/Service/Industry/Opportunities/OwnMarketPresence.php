<?php

declare(strict_types=1);

namespace App\Service\Industry\Opportunities;

final readonly class OwnMarketPresence
{
    /**
     * @param array<string, array<int, OwnUnits>> $unitsByMarketAndType
     * @param list<string> $charactersToReconnect characters whose sell orders cannot be read
     */
    public function __construct(
        private array $unitsByMarketAndType,
        public array $charactersToReconnect,
    ) {
    }

    public function unitsOf(string $market, int $typeId): OwnUnits
    {
        return $this->unitsByMarketAndType[$market][$typeId] ?? new OwnUnits(0, 0);
    }
}
