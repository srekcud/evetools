<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\StockpileStatusResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Stock\AssetsReadState;
use App\Service\Industry\StockpileService;

/**
 * @implements ProviderInterface<StockpileStatusResource>
 */
class StockpileStatusProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly StockpileService $stockpileService,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StockpileStatusResource
    {
        $user = $this->authenticatedUser->require();

        $status = $this->stockpileService->getStockpileStatus($user);

        $resource = new StockpileStatusResource();
        $resource->targetCount = $status['targetCount'];
        $resource->assetsReadState = $status['assetsReadState']?->value;
        $resource->assetsStaleAfterHours = AssetsReadState::STALE_AFTER_HOURS;
        $resource->stages = $status['stages'];
        $resource->kpis = $status['kpis'];
        $resource->shoppingList = $status['shoppingList'];
        $resource->importsWithoutPlan = $status['importsWithoutPlan'];
        $resource->failedProducts = $status['failedProducts'];
        $resource->missingPriceTypeIds = $status['missingPriceTypeIds'];
        $resource->priceSources = $status['priceSources'];

        return $resource;
    }
}
