<?php

declare(strict_types=1);

namespace App\Service\Industry\Opportunities;

final readonly class OwnUnits
{
    public function __construct(
        public int $onSale,
        public int $plannedUnsold,
    ) {
    }

    public function committed(): int
    {
        return max($this->onSale, $this->plannedUnsold);
    }
}
