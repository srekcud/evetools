<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectPurchasesToDeliverResource;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\PurchasesToDeliverBuilder;
use App\Service\UuidOrNotFound;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<ProjectPurchasesToDeliverResource>
 */
final readonly class ProjectPurchasesToDeliverProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private PurchasesToDeliverBuilder $builder,
        private ProjectPurchasesToDeliverResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectPurchasesToDeliverResource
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

        return $this->mapper->toResource($project, $this->builder->build($project));
    }
}
