<?php

declare(strict_types=1);

namespace App\Dto\Intel;

final readonly class JumpRoute
{
    public function __construct(
        public int $jumps,
        public bool $throughAnsiblexGate,
    ) {
    }
}
