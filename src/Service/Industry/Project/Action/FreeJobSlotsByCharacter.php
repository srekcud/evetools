<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

final readonly class FreeJobSlotsByCharacter
{
    /**
     * @param array<string, int> $manufacturing free manufacturing slots by character name
     * @param array<string, int> $reaction free reaction slots by character name
     */
    public function __construct(
        public array $manufacturing = [],
        public array $reaction = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->manufacturing && [] === $this->reaction;
    }

    /**
     * @return array<string, int>
     */
    public function of(bool $isReaction): array
    {
        return $isReaction ? $this->reaction : $this->manufacturing;
    }
}
