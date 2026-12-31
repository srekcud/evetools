<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Repository\Sde\DgmTypeAttributeRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\JitaMarketService;

final readonly class DemoReference
{
    private const int REPROCESSING_SKILL_ATTRIBUTE_ID = 790;

    public function __construct(
        private InvTypeRepository $typeRepository,
        private DgmTypeAttributeRepository $typeAttributes,
        private JitaMarketService $jitaMarketService,
    ) {
    }

    public function typeName(int $typeId): string
    {
        return $this->typeRepository->findByTypeId($typeId)?->getTypeName()
            ?? throw new \RuntimeException(sprintf('Type %d is missing from the SDE: run "make sde-import" first.', $typeId));
    }

    public function jitaPrice(int $typeId): float
    {
        return $this->jitaMarketService->getPrice($typeId)
            ?? throw new \RuntimeException(sprintf('No Jita price for type %d: run "app:sync-jita-market" first.', $typeId));
    }

    public function oreProcessingSkillTypeId(int $oreTypeId): int
    {
        $skillTypeId = $this->typeAttributes->findValuesByTypeIds([$oreTypeId], [self::REPROCESSING_SKILL_ATTRIBUTE_ID])[$oreTypeId][self::REPROCESSING_SKILL_ATTRIBUTE_ID]
            ?? throw new \RuntimeException(sprintf('Type %d has no ore processing skill: run "make sde-import" first.', $oreTypeId));

        return (int) $skillTypeId;
    }
}
