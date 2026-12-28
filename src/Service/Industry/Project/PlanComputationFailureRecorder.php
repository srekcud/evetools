<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Message\ComputeProjectPlan;
use App\Service\Mercure\MercurePublisherService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

final readonly class PlanComputationFailureRecorder
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ManagerRegistry $managerRegistry,
        private MercurePublisherService $mercurePublisher,
    ) {
    }

    public function record(ComputeProjectPlan $message, ?string $error): void
    {
        if (!$this->entityManager->isOpen()) {
            $this->managerRegistry->resetManager();
        }
        $this->entityManager->clear();

        $failed = $this->entityManager->wrapInTransaction(function () use ($message, $error): ?IndustryProject {
            $project = $this->entityManager->find(IndustryProject::class, Uuid::fromString($message->projectId), LockMode::PESSIMISTIC_WRITE);
            if (null === $project || !$project->isAwaitingPlanComputation($message->requestId)) {
                return null;
            }

            return $project->failPlanComputation($error);
        });

        if (null !== $failed) {
            ProjectMembersNotifier::publishToAcceptedMembers($this->mercurePublisher, $failed, ['projectId' => $message->projectId]);
        }
    }
}
