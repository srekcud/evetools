<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Isk;

interface JitaBuyPrices
{
    public function unitBuyPriceOf(int $typeId): ?Isk;
}
