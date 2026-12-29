<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Doctrine;

use App\Industry\Application\FacilityNames;
use App\Repository\CachedStructureRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\StaStationRepository;

final readonly class DoctrineFacilityNames implements FacilityNames
{
    private const int FIRST_STRUCTURE_ID = 1_000_000_000;

    public function __construct(
        private StaStationRepository $staStationRepository,
        private CachedStructureRepository $cachedStructureRepository,
        private IndustryStructureConfigRepository $structureConfigRepository,
    ) {
    }

    public function nameOf(int $stationId): ?string
    {
        if ($stationId < self::FIRST_STRUCTURE_ID) {
            $station = $this->staStationRepository->findByStationId($stationId);

            return $station?->getStationName();
        }

        $structure = $this->cachedStructureRepository->findByStructureId($stationId);
        if (null !== $structure) {
            return $structure->getName();
        }

        $config = $this->structureConfigRepository->findByLocationId($stationId);

        return $config?->getName();
    }
}
