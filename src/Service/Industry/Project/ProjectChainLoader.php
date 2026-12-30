<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectSaleRepository;
use App\Repository\IndustryStructureConfigRepository;

class ProjectChainLoader
{
    public function __construct(
        private readonly IndustryStructureConfigRepository $structureConfigRepository,
        private readonly IndustryProjectContributionRepository $contributionRepository,
        private readonly IndustryProjectSaleRepository $saleRepository,
        private readonly ProjectChainBuilder $chainBuilder,
        private readonly ProjectJobMaterialNeedsLoader $jobMaterialNeedsLoader,
        private readonly ProjectContainerFulfillment $containerFulfillment,
    ) {
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     * @return list<string>
     */
    public function launchableJobLineIdsOf(IndustryProject $project, array $bomLines, ProjectLineFulfillments $fulfillments): array
    {
        return $this->chainBuilder->launchableJobLineIdsOf($bomLines, fn (): ?array => $this->jobMaterialNeedsLoader->load($project, $bomLines), $fulfillments);
    }

    /**
     * @param list<IndustryProjectBomLine>         $bomLines
     * @param \Closure(IndustryProjectBomLine): bool $isWanted
     * @return \Generator<int, IndustryProjectBomLine>
     */
    public function todoJobLinesOf(IndustryProject $project, array $bomLines, ProjectLineFulfillments $fulfillments, \Closure $isWanted): \Generator
    {
        return $this->chainBuilder->todoJobLinesOf($bomLines, fn (): ?array => $this->jobMaterialNeedsLoader->load($project, $bomLines), $fulfillments, $isWanted);
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     */
    public function load(IndustryProject $project, array $bomLines): ProjectChain
    {
        $structureNamesById = [];
        foreach ($this->structureConfigRepository->findByUser($project->getOwner()) as $structureConfig) {
            $structureNamesById[$structureConfig->getId()->toRfc4122()] = $structureConfig->getName();
        }

        $jobMaterialNeeds = $this->jobMaterialNeedsLoader->load($project, $bomLines);

        return $this->chainBuilder->build(
            $project,
            $bomLines,
            $this->contributionRepository->findApprovedByProject($project),
            $this->saleRepository->findByProjectForListing($project),
            $structureNamesById,
            $jobMaterialNeeds,
            $this->containerFulfillment->ofWithJobMaterialNeeds($project, $bomLines, $jobMaterialNeeds),
        );
    }
}
