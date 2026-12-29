<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application\Double;

use App\Industry\Application\JitaSellPrices;
use App\Industry\Domain\Isk;

final readonly class InMemoryJitaSellPrices implements JitaSellPrices
{
    /**
     * @param array<int, float> $sellPrices by typeId
     */
    public function __construct(private array $sellPrices)
    {
    }

    public function sellPricesOf(array $typeIds): array
    {
        $sellPrices = [];
        foreach ($typeIds as $typeId) {
            if (\array_key_exists($typeId, $this->sellPrices)) {
                $sellPrices[$typeId] = new Isk($this->sellPrices[$typeId]);
            }
        }

        return $sellPrices;
    }
}
