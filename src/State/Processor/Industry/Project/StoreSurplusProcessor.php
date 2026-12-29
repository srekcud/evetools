<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Project\ProjectSurplusResource;
use App\Entity\ProjectLifecycle;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\ProjectSurplusBuilder;
use App\Service\Mercure\MercurePublisherService;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\Project\ProjectSurplusResourceMapper;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<mixed, ProjectSurplusResource>
 */
final readonly class StoreSurplusProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private ProjectSurplusBuilder $surplusBuilder,
        private ProjectSurplusResourceMapper $mapper,
        private EntityManagerInterface $entityManager,
        private MercurePublisherService $mercurePublisher,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProjectSurplusResource
    {
        $user = $this->authenticatedUser->require();

        $project = $this->projectRepository->find(UuidOrNotFound::of($uriVariables['projectId'] ?? null, 'Project not found'))
            ?? throw new NotFoundHttpException('Project not found');

        $this->accessChecker->assertAcceptedMember($user, $project);

        if (!$this->accessChecker->isAdminOrOwner($user, $project)) {
            throw new AccessDeniedHttpException('Only the project owner or an admin can store the surplus');
        }

        if (!$project->getLifecycle()->canStoreSurplus()) {
            throw new ConflictHttpException(ProjectLifecycle::SURPLUS_STORING_REFUSAL);
        }

        if ([] === $this->surplusBuilder->build($project)->lines) {
            throw new ConflictHttpException('The project has no surplus to store');
        }

        $this->entityManager->wrapInTransaction(function () use ($project, $user): void {
            $this->entityManager->refresh($project, LockMode::PESSIMISTIC_WRITE);

            try {
                $project->markSurplusStored($user, new \DateTimeImmutable());
            } catch (\DomainException $refusal) {
                throw new ConflictHttpException($refusal->getMessage(), $refusal);
            }
        });

        $this->mercurePublisher->publishGroupProjectEvent($project->getId()->toRfc4122(), 'surplus_stored', []);

        return $this->mapper->toResource($project);
    }
}
