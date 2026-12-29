<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\Industry\Domain\Runs;
use App\Service\Industry\Project\Action\FreeJobSlotsByCharacter;
use App\Service\Industry\Project\Action\JobRunCaps;

final readonly class InMemoryJobRunCaps implements JobRunCaps
{
    /**
     * @param array<string, int> $runsByLineId
     */
    public function __construct(private array $runsByLineId)
    {
    }

    public function capsOf(IndustryProject $project, User $viewer, array $lines, array $maxRunsByLineId, FreeJobSlotsByCharacter $freeSlots): array
    {
        return array_map(static fn (int $runs): Runs => new Runs($runs), $this->runsByLineId);
    }
}
