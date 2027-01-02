<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Industry\Application\BomReconciliation;
use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\ProductionPlanning;
use App\Industry\Application\UserProductionStructures;
use App\Industry\Domain\BlueprintCatalog;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivityRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectBomBuilder;
use App\Service\Industry\Project\ProjectInventorSkills;
use App\Service\Industry\Project\ProjectProductionPlanning;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;
use App\Service\JitaMarketService;
use Doctrine\ORM\EntityManagerInterface;

final class ProjectServiceFactory
{
    public static function create(
        ProductionPlanning $productionPlanning,
        UserProductionStructures $userStructures,
        JitaMarketService $jitaMarketService,
        EntityManagerInterface $entityManager,
        InventionCatalog $inventionCatalog,
        IndustryActivityProductRepository $activityProductRepository,
        IndustryActivityRepository $activityRepository,
        IndustryProjectContributionRepository $contributionRepository,
        IndustryUserSettingsRepository $settingsRepository,
        OriginalBlueprintFinder $originalBlueprintFinder,
        Decryptors $decryptors,
        BlueprintCatalog $blueprintCatalog,
        ProjectInventorSkills $inventorSkills,
    ): IndustryProjectService {
        $projectPlanning = new ProjectProductionPlanning(
            $productionPlanning,
            $userStructures,
            $entityManager,
            $inventionCatalog,
            $activityProductRepository,
            $contributionRepository,
            $settingsRepository,
            $originalBlueprintFinder,
            $decryptors,
        );

        $bomBuilder = new ProjectBomBuilder(
            $projectPlanning,
            $jitaMarketService,
            $entityManager,
            $inventionCatalog,
            $activityProductRepository,
            $activityRepository,
            $contributionRepository,
            $decryptors,
            $blueprintCatalog,
            $inventorSkills,
            new BomReconciliation(),
            new ProjectRawMaterialSafetyMargins($settingsRepository),
        );

        return new IndustryProjectService(
            $projectPlanning,
            $bomBuilder,
            $inventionCatalog,
            $decryptors,
            $entityManager,
        );
    }
}
