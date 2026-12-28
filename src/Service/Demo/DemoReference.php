<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Repository\Sde\InvTypeRepository;
use App\Service\JitaMarketService;

final readonly class DemoReference
{
    public function __construct(
        private InvTypeRepository $typeRepository,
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
}
