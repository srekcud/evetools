<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Market;

use App\Industry\Application\JitaBuyPrices;
use App\Industry\Domain\Isk;
use App\Service\JitaMarketService;

final readonly class CachedJitaBuyPrices implements JitaBuyPrices
{
    public function __construct(private JitaMarketService $jitaMarketService)
    {
    }

    public function unitBuyPriceOf(int $typeId): ?Isk
    {
        $price = $this->jitaMarketService->getBuyPrices([$typeId])[$typeId] ?? null;

        return null === $price ? null : new Isk($price);
    }
}
