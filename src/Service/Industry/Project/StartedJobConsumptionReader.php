<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Repository\IndustryProjectBomLineRepository;

class StartedJobConsumptionReader
{
    public function __construct(
        private readonly IndustryProjectBomLineRepository $bomLineRepository,
        private readonly LaunchedJobNeeds $launchedJobNeeds,
    ) {
    }

    public function of(IndustryProject $project): StartedJobConsumption
    {
        $jobLines = $this->bomLineRepository->findJobLinesWithMatchesByProject($project);
        $launchedNeeds = $this->launchedJobNeeds->of($project, $jobLines);

        return StartedJobConsumption::of($jobLines, $launchedNeeds->needsByLineId, $launchedNeeds->materialTypeIdsByUnderivableLineId);
    }
}
