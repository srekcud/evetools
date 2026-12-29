<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\IndustryProjectResource;
use App\Entity\IndustryProjectParticipant;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectParticipantRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;

/**
 * @implements ProviderInterface<IndustryProjectResource>
 */
class ProjectCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryProjectParticipantRepository $memberRepository,
        private readonly ProjectResourceMapper $mapper,
        private readonly IndustryProjectContributionRepository $contributionRepository,
    ) {
    }

    /** @return IndustryProjectResource[] */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $memberships = $this->memberRepository->findAcceptedWithProjectsByUser($user);
        $projects = array_values(array_map(static fn (IndustryProjectParticipant $membership) => $membership->getProject(), $memberships));
        $membersCountByProject = $this->memberRepository->countAcceptedByProject($projects);
        $approvedValueByProject = $this->contributionRepository->sumApprovedValueByProject($projects);
        $contributionsCountByProject = $this->contributionRepository->countByProject($projects);

        $resources = [];
        foreach ($memberships as $membership) {
            $project = $membership->getProject();
            $resources[] = $this->mapper->projectToResource(
                $project,
                $membership,
                $membersCountByProject[(string) $project->getId()],
                $approvedValueByProject[(string) $project->getId()],
                true,
                $contributionsCountByProject[(string) $project->getId()],
            );
        }

        return $resources;
    }
}
