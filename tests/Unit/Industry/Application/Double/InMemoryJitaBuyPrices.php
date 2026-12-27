<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application\Double;

use App\Industry\Application\JitaBuyPrices;
use App\Industry\Domain\Isk;

final readonly class InMemoryJitaBuyPrices implements JitaBuyPrices
{
    public function __construct(private array $unitBuyPrices)
    {
    }

    public function unitBuyPriceOf(int $typeId): ?Isk
    {
        if (!\array_key_exists($typeId, $this->unitBuyPrices)) {
            return null;
        }

        return new Isk($this->unitBuyPrices[$typeId]);
    }
}
