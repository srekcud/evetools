<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Double;

use App\Entity\IndustryProject;
use App\Service\Industry\Project\ProjectStockNetting;
use App\Service\Industry\Project\StockNettedLines;

final class NoStockNetting extends ProjectStockNetting
{
    public function __construct()
    {
    }

    public function of(IndustryProject $project, array $bomLines, array $containerQuantitiesByTypeId, array $consumedQuantitiesByTypeId): StockNettedLines
    {
        return StockNettedLines::none();
    }
}
