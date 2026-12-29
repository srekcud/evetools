<?php

declare(strict_types=1);

namespace App\Industry\Application;

interface CostIndicesSynchronizer
{
    public function sync(): int;
}
