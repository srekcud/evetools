<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

use App\Constant\EveConstants;
use App\Entity\Sde\InvType;
use App\Industry\Application\ReprocessableOre;
use App\Industry\Application\ReprocessableOres;
use App\Repository\Sde\DgmTypeAttributeRepository;
use App\Repository\Sde\InvTypeMaterialRepository;
use App\Repository\Sde\InvTypeRepository;

final readonly class SdeReprocessableOres implements ReprocessableOres
{
    private const int REPROCESSING_SKILL_ATTRIBUTE_ID = 790;

    public function __construct(
        private InvTypeRepository $invTypeRepository,
        private InvTypeMaterialRepository $invTypeMaterialRepository,
        private DgmTypeAttributeRepository $dgmTypeAttributeRepository,
    ) {
    }

    public function yieldingAnyOf(array $mineralTypeIds): array
    {
        if ([] === $mineralTypeIds) {
            return [];
        }

        $oreTypes = $this->invTypeRepository->findPublishedCompressedOresWithLotSize();
        $oreTypeIds = array_map(static fn (InvType $oreType): int => $oreType->getTypeId(), $oreTypes);
        $materialsByOreTypeId = $this->invTypeMaterialRepository->findByTypeIds($oreTypeIds);
        $skillTypeIdsByOreTypeId = $this->dgmTypeAttributeRepository->findValuesByTypeIds($oreTypeIds, [self::REPROCESSING_SKILL_ATTRIBUTE_ID]);
        $outputTypeIds = [];
        foreach ($materialsByOreTypeId as $materials) {
            foreach ($materials as $material) {
                $outputTypeIds[$material->getMaterialTypeId()] = $material->getMaterialTypeId();
            }
        }
        $outputTypes = $this->invTypeRepository->findByTypeIds(array_values($outputTypeIds));

        $ores = [];
        foreach ($oreTypes as $oreType) {
            $oreTypeId = $oreType->getTypeId();
            $skillTypeId = $skillTypeIdsByOreTypeId[$oreTypeId][self::REPROCESSING_SKILL_ATTRIBUTE_ID] ?? null;
            $lotSize = $oreType->getPortionSize();
            $materials = $materialsByOreTypeId[$oreTypeId] ?? [];
            if (null === $skillTypeId || null === $lotSize || [] === $materials) {
                continue;
            }

            $mineralQuantitiesPerLot = [];
            $yieldsOnlyMinerals = true;
            foreach ($materials as $material) {
                $outputType = $outputTypes[$material->getMaterialTypeId()] ?? null;
                if (null === $outputType || EveConstants::MINERAL_GROUP_ID !== $outputType->getGroup()->getGroupId()) {
                    $yieldsOnlyMinerals = false;
                    break;
                }
                $mineralQuantitiesPerLot[$material->getMaterialTypeId()] = $material->getQuantity();
            }
            if (!$yieldsOnlyMinerals || [] === array_intersect_key($mineralQuantitiesPerLot, array_flip($mineralTypeIds))) {
                continue;
            }

            $ores[] = new ReprocessableOre($oreTypeId, $oreType->getTypeName(), $lotSize, (int) $skillTypeId, $mineralQuantitiesPerLot);
        }

        return $ores;
    }
}
