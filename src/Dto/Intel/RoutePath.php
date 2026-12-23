<?php

declare(strict_types=1);

namespace App\Dto\Intel;

final readonly class RoutePath
{
    /**
     * @param list<int> $systems
     * @param list<int> $viaAnsiblexFromPreviousIds
     */
    public function __construct(
        public int $jumps,
        public bool $viaAnsiblexGate,
        public array $systems,
        public array $viaAnsiblexFromPreviousIds,
    ) {
    }
}
