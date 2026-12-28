<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\ProjectPurchaseResource;
use App\Repository\IndustryProjectPurchaseRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\UuidOrNotFound;
use App\State\Provider\Industry\Project\ProjectAccessChecker;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<ProjectPurchaseResource>
 */
class PurchaseDeleteProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryProjectRepository $projectRepository,
        private readonly IndustryProjectPurchaseRepository $purchaseRepository,
        private readonly ProjectAccessChecker $accessChecker,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectPurchaseResource
    {
        $user = $this->authenticatedUser->require();

        $project = $this->projectRepository->find(UuidOrNotFound::of($uriVariables['projectId'], 'Project not found'));
        if ($project === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);

        $purchase = $this->purchaseRepository->find(UuidOrNotFound::of($uriVariables['id'], 'Purchase not found'));
        if ($purchase === null || $purchase->getBomLine()->getProject() !== $project) {
            throw new NotFoundHttpException('Purchase not found');
        }

        $buyer = $purchase->getBuyer() ?? $project->getOwnerParticipant();
        if ($project->getOwner() !== $user && $buyer->getUser() !== $user) {
            throw new AccessDeniedHttpException('Only the buyer or the project owner can delete this purchase');
        }

        return ProjectPurchaseResource::fromEntity($purchase);
    }
}
