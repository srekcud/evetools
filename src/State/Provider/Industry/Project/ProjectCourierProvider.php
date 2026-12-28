<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectCourierResource;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\Courier\CourierOverviewBuilder;
use App\Service\Industry\Project\DerivedContributionService;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\Project\ProjectCourierResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<ProjectCourierResource>
 */
final readonly class ProjectCourierProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private CourierOverviewBuilder $overviewBuilder,
        private ProjectCourierResourceMapper $mapper,
        private DerivedContributionService $derivedContributions,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectCourierResource
    {
        $user = $this->authenticatedUser->require();

        $projectId = $uriVariables['projectId'] ?? null;
        if (null === $projectId) {
            throw new NotFoundHttpException('Project not found');
        }

        $project = $this->projectRepository->find(UuidOrNotFound::of($projectId, 'Project not found'));
        if (null === $project) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);

        $overview = $this->overviewBuilder->build($project, $user);
        $this->derivedContributions->syncCourier($project, $overview->contract);

        return $this->mapper->toResource($project, $overview);
    }
}
