<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Market;

use App\Industry\Application\JitaSellPrices;
use App\Industry\Domain\Isk;
use App\Service\JitaMarketService;

final readonly class JitaSellPriceReader implements JitaSellPrices
{
    public function __construct(private JitaMarketService $jitaMarketService)
    {
    }

    public function sellPricesOf(array $typeIds): array
    {
        $sellPrices = [];
        foreach ($this->jitaMarketService->getPricesWithFallback($typeIds) as $typeId => $price) {
            if (null !== $price) {
                $sellPrices[$typeId] = new Isk($price);
            }
        }

        return $sellPrices;
    }
}
