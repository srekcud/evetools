<?php

declare(strict_types=1);

namespace App\Service\Planetary;

use App\Entity\User;
use App\Repository\PlanetaryPlanTemplateRepository;
use App\Service\Industry\SalesFees\SellerSalesFeesResolver;
use App\Service\JitaMarketService;
use App\Service\StructureMarketService;

class PlanetaryEstimatePricer
{
    public function __construct(
        private readonly PlanetaryPlanTemplateRepository $templateRepository,
        private readonly StructureMarketService $structureMarketService,
        private readonly JitaMarketService $jitaMarketService,
        private readonly SellerSalesFeesResolver $salesFeesResolver,
        private readonly int $defaultMarketStructureId,
    ) {
    }

    /**
     * @param list<int> $typeIds
     */
    public function forUser(User $user, array $typeIds): PlanetaryEstimatePricing
    {
        return new PlanetaryEstimatePricing('', null, null, []);
    }
}
