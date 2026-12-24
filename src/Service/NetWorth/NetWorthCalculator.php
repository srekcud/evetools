<?php

declare(strict_types=1);

namespace App\Service\NetWorth;

use App\Entity\Character;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedCharacterBuyOrderRepository;
use App\Repository\CachedCharacterOrderRepository;
use App\Service\JitaMarketService;

final class NetWorthCalculator
{
    public function __construct(
        private readonly CachedAssetRepository $assets,
        private readonly CachedCharacterOrderRepository $sellOrders,
        private readonly CachedCharacterBuyOrderRepository $buyOrders,
        private readonly JitaMarketService $jitaMarketService,
    ) {
    }

    public function calculate(User $user): NetWorthBreakdown
    {
        $characters = $user->getCharacters()->toArray();
        $synced = count(array_filter($characters, fn (Character $character): bool => $this->assets->hasCharacterAssets($character)));
        [$inventoryValue, $unpricedTypeCount] = $this->valueInventory($this->assets->getAggregatedQuantitiesByUser($user));

        return new NetWorthBreakdown(
            characterCount: count($characters),
            inventoryCharactersSynced: $synced,
            inventoryCharactersNeverSynced: count($characters) - $synced,
            inventoryValue: $inventoryValue,
            inventoryUnpricedTypeCount: $unpricedTypeCount,
            sellOrdersValue: $this->sellOrders->sumRemainingValueByUser($user),
            buyOrdersValue: $this->buyOrders->sumRemainingValueByUser($user),
        );
    }

    /**
     * @param array<int, int> $quantitiesByTypeId
     *
     * @return array{float, int}
     */
    private function valueInventory(array $quantitiesByTypeId): array
    {
        if ($quantitiesByTypeId === []) {
            return [0.0, 0];
        }

        $prices = $this->jitaMarketService->getPrices(array_keys($quantitiesByTypeId));
        $value = 0.0;
        $unpricedTypeCount = 0;

        foreach ($quantitiesByTypeId as $typeId => $quantity) {
            $price = $prices[$typeId] ?? null;
            if ($price === null) {
                ++$unpricedTypeCount;
                continue;
            }
            $value += $price * $quantity;
        }

        return [$value, $unpricedTypeCount];
    }
}
