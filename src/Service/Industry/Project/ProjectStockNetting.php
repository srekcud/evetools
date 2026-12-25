<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;

class ProjectStockNetting
{
    public function __construct(
        private readonly IndustryProjectService $projectService,
        private readonly ProjectJobMaterialNeedsLoader $needsLoader,
    ) {
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     * @param array<int, int>              $containerQuantitiesByTypeId
     * @param array<int, int>              $consumedQuantitiesByTypeId
     */
    public function of(IndustryProject $project, array $bomLines, array $containerQuantitiesByTypeId, array $consumedQuantitiesByTypeId): StockNettedLines
    {
        return StockNettedLines::none();
    }
}
