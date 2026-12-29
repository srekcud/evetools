<?php

declare(strict_types=1);

namespace App\Industry\Application;

interface AdjustedPricesSynchronizer
{
    public function sync(): int;
}
