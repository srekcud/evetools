<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Industry\Application\Decryptors;
use App\Industry\Application\ProductionPlanning;
use App\Industry\Application\UserProductionStructures;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Industry\InventionService;
use Doctrine\ORM\EntityManagerInterface;

class ProjectProductionPlanning
{
    public function __construct(
        private readonly ProductionPlanning $productionPlanning,
        private readonly UserProductionStructures $userStructures,
        private readonly EntityManagerInterface $entityManager,
        private readonly InventionService $inventionService,
        private readonly IndustryActivityProductRepository $activityProductRepository,
        private readonly IndustryProjectContributionRepository $contributionRepository,
        private readonly IndustryUserSettingsRepository $settingsRepository,
        private readonly OriginalBlueprintFinder $originalBlueprintFinder,
        private readonly Decryptors $decryptors,
    ) {
    }
}
