<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

final readonly class UndeclaredConsumptionLine
{
    public function __construct(
        public int $typeId,
        public string $typeName,
        public int $quantity,
        public ?float $value,
    ) {
    }
}
