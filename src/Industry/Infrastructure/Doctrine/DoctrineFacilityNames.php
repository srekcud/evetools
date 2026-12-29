<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Doctrine;

use App\Industry\Application\FacilityNames;
use App\Repository\CachedStructureRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\StaStationRepository;

final readonly class DoctrineFacilityNames implements FacilityNames
{
    public function __construct(
        private StaStationRepository $staStationRepository,
        private CachedStructureRepository $cachedStructureRepository,
        private IndustryStructureConfigRepository $structureConfigRepository,
    ) {
    }

    public function nameOf(int $stationId): ?string
    {
        return null;
    }
}
