<?php

declare(strict_types=1);

namespace App\Service\Market;

use App\Repository\CachedStructureRepository;
use App\Repository\Sde\MapSolarSystemRepository;

class StructureRegionResolver
{
    public function __construct(
        private readonly CachedStructureRepository $cachedStructureRepository,
        private readonly MapSolarSystemRepository $solarSystemRepository,
    ) {
    }

    public function regionIdOf(int $structureId): ?int
    {
        $solarSystemId = $this->cachedStructureRepository->findByStructureId($structureId)?->getSolarSystemId();
        if (null === $solarSystemId) {
            return null;
        }

        return $this->solarSystemRepository->find($solarSystemId)?->getRegionId();
    }
}
