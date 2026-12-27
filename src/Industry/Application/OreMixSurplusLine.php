<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Isk;

final readonly class OreMixSurplusLine
{
    public function __construct(
        public int $typeId,
        public int $quantity,
        public ?Isk $jitaBuyValue,
    ) {
    }
}
