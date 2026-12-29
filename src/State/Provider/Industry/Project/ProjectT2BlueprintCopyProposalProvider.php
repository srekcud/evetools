<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectT2BlueprintCopyProposalResource;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\T2BlueprintCopyProposer;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\Project\ProjectT2BlueprintCopyProposalResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<ProjectT2BlueprintCopyProposalResource>
 */
final readonly class ProjectT2BlueprintCopyProposalProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private T2BlueprintCopyProposer $proposer,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectT2BlueprintCopyProposalResource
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

        $this->accessChecker->assertOwner($user, $project);

        return ProjectT2BlueprintCopyProposalResourceMapper::toResource($projectId, $this->proposer->proposalOf($project));
    }
}
