<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Project\ProjectSetupResource;
use App\ApiResource\Input\Industry\Project\SaveProjectSetupInput;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Message\ComputeProjectPlan;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\IndustryBlacklistService;
use App\Service\Industry\Project\ProjectWorkStationChoices;
use App\Service\Industry\Project\SourcingMarketAccess;
use App\Service\Industry\Project\SourcingMarketChoices;
use App\Service\Mercure\MercurePublisherService;
use App\Service\UuidOrNotFound;
use App\State\Provider\Industry\Project\ProjectAccessChecker;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @implements ProcessorInterface<SaveProjectSetupInput, ProjectSetupResource>
 */
final readonly class SaveProjectSetupProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private SourcingMarketAccess $access,
        private ProjectWorkStationChoices $workStationChoices,
        private IndustryProjectBomLineRepository $bomLineRepository,
        private EntityManagerInterface $entityManager,
        private MercurePublisherService $mercurePublisher,
        private MessageBusInterface $messageBus,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProjectSetupResource
    {
        \assert($data instanceof SaveProjectSetupInput);

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

        $project = $this->projectRepository->find(UuidOrNotFound::of($uriVariables['projectId'] ?? null, 'Project not found'));
        if (null === $project) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAdminOrOwner($user, $project);
        $this->access->assertMayChoose($user, $project);

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('The setup of a completed project cannot be saved');
        }

        [$resource, $computation] = $this->entityManager->wrapInTransaction(function () use ($project, $data): array {
            $this->entityManager->refresh($project, LockMode::PESSIMISTIC_WRITE);

            return $this->save($project, $data);
        });

        if (null !== $computation) {
            $this->send($computation, $project);
        }

        BomLineMarkNotifier::notifyProjectChanged($this->mercurePublisher, $project);

        return $resource;
    }

    private function send(ComputeProjectPlan $computation, IndustryProject $project): void
    {
        try {
            $this->messageBus->dispatch($computation);
        } catch (MessengerException $e) {
            $this->entityManager->wrapInTransaction(function () use ($project, $computation): void {
                $this->entityManager->refresh($project, LockMode::PESSIMISTIC_WRITE);
                if ($project->isAwaitingPlanComputation($computation->requestId)) {
                    $project->failPlanComputation(null);
                }
            });
            BomLineMarkNotifier::notifyProjectChanged($this->mercurePublisher, $project);

            throw new ServiceUnavailableHttpException(null, 'The plan computation could not be started', $e);
        }
    }

    /**
     * @return array{ProjectSetupResource, ComputeProjectPlan|null}
     */
    private function save(IndustryProject $project, SaveProjectSetupInput $data): array
    {
        $previousStations = $project->getWorkStations();
        $previousTypeIds = $project->getBlacklistTypeIds();

        try {
            $stationsChanged = $this->workStationChoices->apply($project, $data->workStations);
        } catch (\InvalidArgumentException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        $sentTypeIds = $data->blacklistTypeIds;
        $blacklistChanged = null !== $sentTypeIds && !IndustryBlacklistService::isSameSet($sentTypeIds, $previousTypeIds);
        if ($blacklistChanged) {
            $project->setBlacklistTypeIds($sentTypeIds);
        }

        $computation = null;
        $marketsApplied = null;
        if ($stationsChanged || $blacklistChanged || $project->isPlanComputing()) {
            $computation = new ComputeProjectPlan($project->getId()->toRfc4122(), Uuid::v4()->toRfc4122());
            $project->requestPlanComputation($computation->requestId, $previousStations, $previousTypeIds, $data->markets);
        } else {
            $marketsApplied = $this->applyMarkets($project, $data->markets);
        }
        $this->entityManager->flush();

        $resource = new ProjectSetupResource();
        $resource->id = $project->getId()->toRfc4122();
        $resource->bomRebuilt = false;
        $resource->marketsApplied = $marketsApplied;
        $resource->planStatus = $project->getPlanStatus()->value;

        return [$resource, $computation];
    }

    /**
     * @param array<int|string, string> $markets
     */
    private function applyMarkets(IndustryProject $project, array $markets): int
    {
        try {
            return SourcingMarketChoices::apply($this->bomLineRepository->findMaterialsByProject($project), $markets);
        } catch (\RuntimeException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }
}
