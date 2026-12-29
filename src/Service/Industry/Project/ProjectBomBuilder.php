<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Industry\Application\BomReconciliation;
use App\Industry\Application\Decryptors;
use App\Industry\Domain\BlueprintCatalog;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivityRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Industry\InventionService;
use App\Service\JitaMarketService;
use Doctrine\ORM\EntityManagerInterface;

class ProjectBomBuilder
{
    public function __construct(
        private readonly ProjectProductionPlanning $projectPlanning,
        private readonly JitaMarketService $jitaMarketService,
        private readonly EntityManagerInterface $entityManager,
        private readonly InventionService $inventionService,
        private readonly IndustryActivityProductRepository $activityProductRepository,
        private readonly IndustryActivityRepository $activityRepository,
        private readonly IndustryProjectContributionRepository $contributionRepository,
        private readonly OriginalBlueprintFinder $originalBlueprintFinder,
        private readonly Decryptors $decryptors,
        private readonly BlueprintCatalog $blueprintCatalog,
        private readonly ProjectInventorSkills $inventorSkills,
        private readonly BomReconciliation $bomReconciliation,
    ) {
    }
}
