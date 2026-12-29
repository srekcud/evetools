<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectContributionResource;
use App\Entity\IndustryProjectContribution;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<ProjectContributionResource>
 */
class ProjectContributionCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryProjectRepository $projectRepository,
        private readonly IndustryProjectContributionRepository $contributionRepository,
        private readonly ProjectAccessChecker $accessChecker,
        private readonly ProjectResourceMapper $mapper,
    ) {
    }

    /**
     * @return ProjectContributionResource[]
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $projectId = $uriVariables['projectId'] ?? null;
        if ($projectId === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $project = $this->projectRepository->find(UuidOrNotFound::of($projectId, 'Project not found'));
        if ($project === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);

        $contributions = $this->contributionRepository->findByProjectForListing($project);

        return array_map(
            fn (IndustryProjectContribution $contribution) => $this->mapper->contributionToResource($contribution, $user),
            $contributions,
        );
    }
}
