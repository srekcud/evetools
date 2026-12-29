<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application\Double;

use App\Industry\Application\JitaSellPrices;

final class RecordingJitaSellPrices implements JitaSellPrices
{
    /** @var list<list<int>> */
    public array $requests = [];

    public function __construct(private readonly JitaSellPrices $sellPrices)
    {
    }

    public function sellPricesOf(array $typeIds): array
    {
        $this->requests[] = $typeIds;

        return $this->sellPrices->sellPricesOf($typeIds);
    }
}
