<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class LaunchJobGroup
{
    public function __construct(
        public ?string $characterName,
        public int $runs,
        public int $count,
    ) {
    }

    /**
     * @return array{characterName: string|null, runs: int, count: int}
     */
    public function toArray(): array
    {
        return ['characterName' => $this->characterName, 'runs' => $this->runs, 'count' => $this->count];
    }
}
