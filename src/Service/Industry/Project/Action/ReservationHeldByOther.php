<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

final readonly class ReservationHeldByOther
{
    public function __construct(
        public ?string $characterName,
        public int $quantity,
    ) {
    }

    /**
     * @return array{characterName: ?string, quantity: int}
     */
    public function toArray(): array
    {
        return ['characterName' => $this->characterName, 'quantity' => $this->quantity];
    }
}
