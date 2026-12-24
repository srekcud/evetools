<?php

declare(strict_types=1);

namespace App\Service\NetWorth;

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
        return new NetWorthBreakdown(0, 0, 0, 0.0, 0, 0.0, 0.0);
    }
}
