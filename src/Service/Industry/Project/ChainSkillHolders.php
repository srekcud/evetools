<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Industry\Domain\CharacterSkills;

interface ChainSkillHolders
{
    /**
     * @param list<ProjectChainNode> $nodes
     *
     * @return array<string, list<CharacterSkills>> node id => characters that installed a linked job or hold a reservation on the line
     */
    public function assignedTo(IndustryProject $project, array $nodes): array;

    /**
     * @return list<CharacterSkills> characters of the accepted participants
     */
    public function candidatesOf(IndustryProject $project): array;
}
