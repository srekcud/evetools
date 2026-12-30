<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;

final readonly class StationsAwaitingContainer
{
    public function __construct(
        private ProjectContainerStations $stations,
        private StationQuantitiesSource $quantities,
    ) {
    }

    /**
     * @return list<ProjectContainerStation>|null null when the quantities to bring cannot be read
     */
    public function of(IndustryProject $project): ?array
    {
        $stationsWithoutContainer = array_values(array_filter(
            $this->stations->of($project),
            static fn (ProjectContainerStation $station): bool => null !== $station->locationId && null === $station->containerId,
        ));
        if ([] === $stationsWithoutContainer) {
            return [];
        }

        $locationIdsWithSomethingToBring = $this->locationIdsWithSomethingToBring($project);
        if (null === $locationIdsWithSomethingToBring) {
            return null;
        }

        return array_values(array_filter(
            $stationsWithoutContainer,
            static fn (ProjectContainerStation $station): bool => null !== $station->locationId && isset($locationIdsWithSomethingToBring[$station->locationId]),
        ));
    }

    /**
     * @return array<int, true>|null
     */
    private function locationIdsWithSomethingToBring(IndustryProject $project): ?array
    {
        $locationIds = [];
        foreach ($this->quantities->of($project) as $typeQuantities) {
            if (null === $typeQuantities->stations) {
                return null;
            }

            foreach ($typeQuantities->stations as $quantity) {
                if (null !== $quantity->locationId && self::stillToBring($quantity) > 0) {
                    $locationIds[$quantity->locationId] = true;
                }
            }
        }

        return $locationIds;
    }

    private static function stillToBring(StationQuantity $quantity): int
    {
        return max(0, $quantity->needed - $quantity->consumed - ($quantity->inTransit ?? 0));
    }
}
