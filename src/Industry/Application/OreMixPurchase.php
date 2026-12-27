<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Cost;
use App\Industry\Domain\Isk;

final readonly class OreMixPurchase
{
    /**
     * @param list<OreMixOreLine>     $ores
     * @param list<OreMixDirectLine>  $direct
     * @param list<OreMixSurplusLine> $surplus
     */
    public function __construct(
        public Cost $deliveredCost,
        public ?float $volume,
        public array $ores,
        public array $direct,
        public array $surplus,
        public ?Isk $refineryTax,
        public bool $excludesRefineryTax,
        public ?Isk $surplusValue,
        public ?Isk $indicativeNetCost,
    ) {
    }
}
