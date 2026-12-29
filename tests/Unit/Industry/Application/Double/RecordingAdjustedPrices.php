<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application\Double;

use App\Industry\Application\AdjustedPrices;
use App\Industry\Domain\Isk;

final class RecordingAdjustedPrices implements AdjustedPrices
{
    public array $requests = [];

    public function __construct(private readonly AdjustedPrices $prices)
    {
    }

    public function adjustedPriceOf(int $typeId): ?Isk
    {
        $this->requests[] = $typeId;

        return $this->prices->adjustedPriceOf($typeId);
    }

    public function adjustedPricesOf(array $typeIds): array
    {
        foreach ($typeIds as $typeId) {
            $this->requests[] = $typeId;
        }

        return $this->prices->adjustedPricesOf($typeIds);
    }
}
