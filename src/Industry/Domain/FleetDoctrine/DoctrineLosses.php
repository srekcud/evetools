<?php

declare(strict_types=1);

namespace App\Industry\Domain\FleetDoctrine;

final readonly class DoctrineLosses
{
    /**
     * @param list<HullLoss> $hulls
     */
    private function __construct(public array $hulls)
    {
    }

    /**
     * @param list<int> $lostShipTypeIds one entry per loss
     * @param array<int, list<string>> $doctrineNamesByHullTypeId
     */
    public static function tally(array $lostShipTypeIds, array $doctrineNamesByHullTypeId): self
    {
        $lossesByHullTypeId = array_count_values($lostShipTypeIds);
        uksort(
            $lossesByHullTypeId,
            static fn (int $first, int $second): int => [$lossesByHullTypeId[$second], $first] <=> [$lossesByHullTypeId[$first], $second],
        );

        $hulls = [];
        foreach ($lossesByHullTypeId as $hullTypeId => $losses) {
            $hulls[] = new HullLoss($hullTypeId, $losses, $doctrineNamesByHullTypeId[$hullTypeId] ?? []);
        }

        return new self($hulls);
    }

    /**
     * @return array<int, int> quantity to add to the stockpile target of each doctrine hull, keyed by type id
     */
    public function restockQuantities(): array
    {
        $quantities = [];
        foreach ($this->hulls as $hull) {
            if ($hull->isInDoctrine()) {
                $quantities[$hull->hullTypeId] = $hull->losses;
            }
        }

        return $quantities;
    }
}
