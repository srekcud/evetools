<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Market;

use App\Industry\Application\JitaSellPrices;
use App\Service\JitaMarketService;

final readonly class JitaSellPriceReader implements JitaSellPrices
{
    public function __construct(private JitaMarketService $jitaMarketService)
    {
    }

    public function sellPricesOf(array $typeIds): array
    {
        return [];
    }
}
