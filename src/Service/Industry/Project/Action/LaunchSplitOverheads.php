<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\LaunchJobGroup;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Project\LaunchedJobNeeds;

final readonly class LaunchSplitOverheads
{
    public function __construct(
        private BlueprintCatalog $blueprints,
        private LaunchedJobNeeds $jobNeeds,
        private InvTypeRepository $types,
    ) {
    }

    /**
     * @param list<LaunchJobGroup> $groups
     */
    public function of(IndustryProject $project, IndustryProjectBomLine $line, int $remainingRuns, array $groups): ?LaunchSplitOverhead
    {
        return null;
    }
}
