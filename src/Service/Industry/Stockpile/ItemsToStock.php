<?php

declare(strict_types=1);

namespace App\Service\Industry\Stockpile;

final readonly class ItemsToStock
{
    /**
     * @param list<array{typeId: int, typeName: string, quantity: int}> $items
     * @param list<string> $unresolvedNames
     */
    public function __construct(
        public array $items,
        public array $unresolvedNames,
    ) {
    }
}
