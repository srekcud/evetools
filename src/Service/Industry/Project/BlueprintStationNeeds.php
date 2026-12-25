<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

final class BlueprintStationNeeds
{
    /** @var array<int, array<int, array{needed: int, consumed: int}>> */
    private array $figures = [];
    private bool $consumptionUnknown = false;

    public function add(int $typeId, int $stationKey, int $needed, int $consumed): void
    {
        $this->figures[$typeId][$stationKey] ??= ['needed' => 0, 'consumed' => 0];
        $this->figures[$typeId][$stationKey]['needed'] += $needed;
        $this->figures[$typeId][$stationKey]['consumed'] += $consumed;
    }

    public function markConsumptionUnknown(): void
    {
        $this->consumptionUnknown = true;
    }

    public function isConsumptionUnknown(): bool
    {
        return $this->consumptionUnknown;
    }

    /**
     * @return array<int, array<int, array{needed: int, consumed: int}>> by type id, by station key
     */
    public function figures(): array
    {
        return $this->figures;
    }
}
