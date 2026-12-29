<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Enum\ProjectStatus;
use App\Message\ComputeProjectPlan;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\PlanComputationFailureRecorder;
use App\Service\Industry\Project\ProjectMembersNotifier;
use App\Service\Industry\Project\ProjectWorkStationChoices;
use App\Service\Industry\Project\SourcingMarketChoices;
use App\Service\Mercure\MercurePublisherService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler]
final readonly class ComputeProjectPlanHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private IndustryProjectService $projectService,
        private ProjectWorkStationChoices $workStationChoices,
        private PlanComputationFailureRecorder $failureRecorder,
        private MercurePublisherService $mercurePublisher,
    ) {
    }

    public function __invoke(ComputeProjectPlan $message): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        $refusal = null;
        try {
            $project = $this->entityManager->find(IndustryProject::class, Uuid::fromString($message->projectId), LockMode::PESSIMISTIC_WRITE);
            if (null !== $project && !$project->isAwaitingPlanComputation($message->requestId)) {
                $project = null;
            }
            if (null !== $project) {
                $refusal = $this->refusalOfTheRequest($project);
            }
            if (null === $refusal) {
                $this->entityManager->flush();
                $connection->commit();
            }
        } catch (\Throwable $failure) {
            $connection->rollBack();
            $this->entityManager->clear();

            throw $failure;
        }

        if (null !== $refusal) {
            $connection->rollBack();
            $this->failureRecorder->record($message, $refusal->getMessage());

            return;
        }

        if (null !== $project) {
            ProjectMembersNotifier::publishToAcceptedMembers($this->mercurePublisher, $project, ['projectId' => $message->projectId]);
        }
    }

    private function refusalOfTheRequest(IndustryProject $project): \InvalidArgumentException|\RuntimeException|null
    {
        $workStations = $project->getPendingPlanWorkStations();
        $blacklistTypeIds = $project->getPendingPlanBlacklistTypeIds();
        $markets = $project->getPendingPlanMarkets();
        $project->markPlanReady();

        try {
            $this->workStationChoices->apply($project, $workStations);
            if (null !== $blacklistTypeIds) {
                $project->changeProductionSettings($project->getProductionSettings()->withBlacklistTypeIds($blacklistTypeIds));
            }
            $this->projectService->buildBom($project, $project->getOwner(), refuseToDropWorkedLines: ProjectStatus::Draft !== $project->getStatus());
            SourcingMarketChoices::apply($project->getBomItems()->filter(static fn (IndustryProjectBomLine $line): bool => !$line->isJob()), $markets);
        } catch (\InvalidArgumentException|\RuntimeException $refusal) {
            return $refusal;
        }

        return null;
    }
}
