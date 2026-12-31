<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Repository\Sde\InvTypeRepository;
use App\Repository\TypePackagedVolumeRepository;
use App\Service\Industry\ShipPackagedVolumes;
use App\Service\Memory\ReadScopeMemory;

class ProductPackagedVolumes
{
    private const int SHIP_CATEGORY_ID = 6;

    public function __construct(
        private readonly TypePackagedVolumeRepository $syncedVolumes,
        private readonly InvTypeRepository $types,
        private readonly ReadScopeMemory $memory = new ReadScopeMemory(),
    ) {
    }

    public function volumeOf(int $typeId): ?float
    {
        return $this->memory->remember('packaged-volume', $typeId, fn (): ?float => $this->read($typeId));
    }

    private function read(int $typeId): ?float
    {
        $synced = $this->syncedVolumes->findByTypeId($typeId);
        if (null !== $synced) {
            return $synced;
        }

        $type = $this->types->find($typeId);
        if (null === $type) {
            return null;
        }

        if (self::SHIP_CATEGORY_ID === $type->getGroup()->getCategory()->getCategoryId()) {
            return ShipPackagedVolumes::ofGroup($type->getGroup()->getGroupId());
        }

        return $type->getVolume();
    }
}
