<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Industry\Domain\BlueprintEfficiency;

final readonly class IdenticalProductGroup
{
    public function __construct(
        public int $typeId,
        public string $typeName,
        public int $runs,
        public BlueprintEfficiency $efficiency,
    ) {
    }
}
