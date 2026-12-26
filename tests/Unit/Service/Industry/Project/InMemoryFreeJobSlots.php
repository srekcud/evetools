<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\Service\Industry\Project\Action\FreeJobSlots;

final readonly class InMemoryFreeJobSlots implements FreeJobSlots
{
    /**
     * @param array<string, int> $manufacturing
     * @param array<string, int> $reaction
     */
    public function __construct(private array $manufacturing = [], private array $reaction = [])
    {
    }

    public function of(IndustryProject $project, User $viewer): array
    {
        return ['manufacturing' => $this->manufacturing, 'reaction' => $this->reaction];
    }
}
