<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

use App\Dto\CharacterLossReading;
use App\Industry\Domain\FleetDoctrine\DoctrineLosses;
use App\Service\Industry\Stockpile\ItemsToStock;

final readonly class FleetDoctrineLossesReport
{
    /**
     * @param list<CharacterLossReading> $readings
     * @param array<int, string> $hullNames
     */
    public function __construct(
        public int $days,
        public DoctrineLosses $losses,
        public array $readings,
        public array $hullNames,
    ) {
    }

    public function restockItems(): ItemsToStock
    {
        $items = [];
        foreach ($this->losses->restockQuantities() as $hullTypeId => $quantity) {
            $items[] = ['typeId' => $hullTypeId, 'typeName' => $this->hullNames[$hullTypeId] ?? '#' . $hullTypeId, 'quantity' => $quantity];
        }

        return new ItemsToStock($items, []);
    }
}
