<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

use App\Dto\CharacterLossReading;
use App\Enum\LossReadingStatus;
use App\Industry\Domain\FleetDoctrine\DoctrineLosses;
use App\Industry\Domain\FleetDoctrine\HullLoss;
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

    /**
     * @return list<array{hullTypeId: int, hullName: ?string, losses: int, doctrineNames: list<string>, inDoctrine: bool}>
     */
    public function hullRows(): array
    {
        return array_map(
            fn (HullLoss $hull): array => [
                'hullTypeId' => $hull->hullTypeId,
                'hullName' => $this->hullNames[$hull->hullTypeId] ?? null,
                'losses' => $hull->losses,
                'doctrineNames' => $hull->doctrineNames,
                'inDoctrine' => $hull->isInDoctrine(),
            ],
            $this->losses->hulls,
        );
    }

    /**
     * @return list<array{characterId: int, characterName: string, status: string, lossCount: ?int}>
     */
    public function characterRows(): array
    {
        return array_map(
            static fn (CharacterLossReading $reading): array => [
                'characterId' => $reading->eveCharacterId,
                'characterName' => $reading->characterName,
                'status' => $reading->status->value,
                'lossCount' => \in_array($reading->status, [LossReadingStatus::Read, LossReadingStatus::Partial], true) ? \count($reading->lostShipTypeIds) : null,
            ],
            $this->readings,
        );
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
