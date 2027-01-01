<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Cost;
use App\Industry\Domain\Isk;

final readonly class DeliveredSourcingOption
{
    public function __construct(
        public SourcingChoice $kind,
        public Cost $total,
        public Cost $price,
        public Cost $installation,
        public Cost $transport,
        public bool $eligible,
        public ?int $availableQuantity = null,
        public ?string $structureId = null,
        public ?float $slotHours = null,
        public ?Isk $slotCost = null,
    ) {
    }

    public function comparableAmount(): Isk
    {
        $amount = $this->total->amount();

        return null === $this->slotCost ? $amount : new Isk($amount->amount + $this->slotCost->amount);
    }
}
