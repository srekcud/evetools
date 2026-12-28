<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\Character;
use App\Entity\User;

final readonly class DemoWorld
{
    /**
     * @param non-empty-list<Character> $ownerCharacters
     * @param list<User>                $participants
     */
    public function __construct(
        public User $owner,
        public array $ownerCharacters,
        public array $participants,
    ) {
    }

    public function character(int $index): Character
    {
        return $this->ownerCharacters[$index % \count($this->ownerCharacters)];
    }
}
