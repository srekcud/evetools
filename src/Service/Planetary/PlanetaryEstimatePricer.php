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
        $followed = $this->templateRepository->findFollowedByUser($user)[0] ?? null;
        $followedSettings = $followed?->getSettings();
        $saleSource = $followedSettings === null ? PlanetaryPriceSources::DEFAULT_SALE : $followedSettings['saleSource'];
        $hubId = $user->getEffectiveMarketStructureId() ?? $this->defaultMarketStructureId;

        $hubSellPrices = $saleSource === PlanetaryPriceSources::HUB ? $this->structureMarketService->getLowestSellPrices($hubId, $typeIds) : [];
        $jitaSellPrices = $saleSource === PlanetaryPriceSources::JITA_SELL ? $this->jitaMarketService->getPrices($typeIds) : [];
        $jitaBuyPrices = $saleSource === PlanetaryPriceSources::JITA_BUY ? $this->jitaMarketService->getBuyPrices($typeIds) : [];

        $unitPrices = [];
        foreach ($typeIds as $typeId) {
            $unitPrices[$typeId] = PlanetaryPriceSources::sale($saleSource, $hubSellPrices[$typeId] ?? null, $jitaSellPrices[$typeId] ?? null, $jitaBuyPrices[$typeId] ?? null);
        }

        $fees = $this->salesFeesResolver->forUser($user);

        return new PlanetaryEstimatePricing(
            $saleSource,
            $followed?->getName(),
            $fees === null ? null : $fees->brokerFeeRate + $fees->salesTaxRate,
            $unitPrices,
        );
    }
}
