<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Industry\Domain\CharacterSkills;
use App\Service\Industry\Project\ChainSkillHolders;

final readonly class InMemoryChainSkillHolders implements ChainSkillHolders
{
    /**
     * @param array<string, list<CharacterSkills>> $assignedByNodeId
     * @param list<CharacterSkills> $candidates
     */
    public function __construct(private array $assignedByNodeId = [], private array $candidates = [])
    {
    }

    public function assignedTo(IndustryProject $project, array $nodes): array
    {
        return $this->assignedByNodeId;
    }

    public function candidatesOf(IndustryProject $project): array
    {
        return $this->candidates;
    }
}
