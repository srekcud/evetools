<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\StockpileStatusResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Stock\AssetsReadState;
use App\Service\Industry\Stock\IncomingStockReader;
use App\Service\Industry\StockpileService;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProviderInterface<StockpileStatusResource>
 */
class StockpileStatusProvider implements ProviderInterface
{
    private const string RUNNING_JOBS_PARAMETER = 'runningJobs';
    private const string SELL_ORDERS_PARAMETER = 'sellOrders';

    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly StockpileService $stockpileService,
        private readonly IncomingStockReader $incomingStockReader,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StockpileStatusResource
    {
        $user = $this->authenticatedUser->require();

        $query = $this->requestStack->getCurrentRequest()?->query;
        $incoming = $this->incomingStockReader->of(
            $user,
            $query?->getBoolean(self::RUNNING_JOBS_PARAMETER) ?? false,
            $query?->getBoolean(self::SELL_ORDERS_PARAMETER) ?? false,
        );
        $status = $this->stockpileService->getStockpileStatus($user, $incoming);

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
        $resource->incomingSources = [
            'runningJobs' => $incoming->runningJobsCounted,
            'sellOrders' => $incoming->sellOrdersCounted,
            'charactersToReconnect' => $incoming->charactersToReconnect,
            'jobsWithUnknownOutput' => $incoming->jobsWithUnknownOutput,
        ];

        return $resource;
    }
}
