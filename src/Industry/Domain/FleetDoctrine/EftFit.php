<?php

declare(strict_types=1);

namespace App\Industry\Domain\FleetDoctrine;

final readonly class EftFit
{
    /**
     * @param list<EftLine> $lines
     */
    public function __construct(
        public string $hullName,
        public string $name,
        public string $text,
        public array $lines,
    ) {
    }

    /**
     * @return list<array{name: string, quantity: int}>
     */
    public function stockNeeds(): array
    {
        $needs = [['name' => $this->hullName, 'quantity' => 1]];
        foreach ($this->lines as $line) {
            if ($line->quantity > 0) {
                $needs[] = ['name' => $line->name, 'quantity' => $line->quantity];
            }
        }

        return $needs;
    }
}
