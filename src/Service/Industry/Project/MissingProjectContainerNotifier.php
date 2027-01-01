<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectContainerAlert;
use App\Entity\Notification;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectContainerAlertRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Notification\NotificationDispatcher;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class MissingProjectContainerNotifier
{
    private const string TITLE_TEMPLATE = 'No project container at %s';
    private const string MESSAGE_TEMPLATE = 'The project "%s" plans work at %s but has no project container there. Create "%s" so that its deliveries can be tracked.';
    private const string ROUTE_TEMPLATE = '/industry/projects/%s';
    private const string UNTITLED_PROJECT = 'Untitled project';

    public function __construct(
        private readonly IndustryProjectRepository $projectRepository,
        private readonly StationsAwaitingContainer $stationsAwaitingContainer,
        private readonly IndustryProjectContainerAlertRepository $alertRepository,
        private readonly NotificationDispatcher $dispatcher,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function notifyOpenProjectsOfCorporation(int $corporationId): int
    {
        $notifications = 0;
        foreach ($this->projectRepository->findOpenOwnedByCorporation($corporationId) as $project) {
            if (\in_array($project->getStatus(), [ProjectStatus::Selling, ProjectStatus::Completed], true)) {
                continue;
            }

            try {
                $notifications += $this->notifyProject($project);
            } catch (\Throwable $exception) {
                $this->logger->error('Missing project container notification failed', [
                    'projectId' => $project->getId()->toRfc4122(),
                    'exception' => $exception,
                ]);
            }
        }

        return $notifications;
    }

    private function notifyProject(IndustryProject $project): int
    {
        $awaitingStations = $this->stationsAwaitingContainer->of($project);
        if (null === $awaitingStations) {
            return 0;
        }

        $awaitingLocationIds = [];
        foreach ($awaitingStations as $station) {
            $awaitingLocationIds[$station->locationId ?? throw new \LogicException('A station awaiting a container has a location.')] = true;
        }

        $alertedLocationIds = [];
        foreach ($this->alertRepository->findByProject($project) as $alert) {
            if (isset($awaitingLocationIds[$alert->getLocationId()])) {
                $alertedLocationIds[$alert->getLocationId()] = true;
            } else {
                $this->entityManager->remove($alert);
            }
        }

        $notifications = 0;
        foreach ($awaitingStations as $station) {
            $locationId = $station->locationId ?? throw new \LogicException('A station awaiting a container has a location.');
            if (isset($alertedLocationIds[$locationId])) {
                continue;
            }

            $this->notify($project, $station, $locationId);
            $this->entityManager->persist(new IndustryProjectContainerAlert($project, $locationId, new \DateTimeImmutable()));
            ++$notifications;
        }

        $this->entityManager->flush();

        return $notifications;
    }

    private function notify(IndustryProject $project, ProjectContainerStation $station, int $locationId): void
    {
        $projectName = $project->getName() ?? self::UNTITLED_PROJECT;
        $projectId = $project->getId()->toRfc4122();
        if ([] === $station->proposedNames) {
            throw new \LogicException('A station awaiting a container has a proposed name.');
        }

        $this->dispatcher->dispatch(
            $project->getOwner(),
            Notification::CATEGORY_INDUSTRY,
            Notification::LEVEL_WARNING,
            sprintf(self::TITLE_TEMPLATE, $station->structureName),
            sprintf(self::MESSAGE_TEMPLATE, $projectName, $station->structureName, implode(', ', $station->proposedNames)),
            ['projectId' => $projectId, 'locationId' => $locationId],
            sprintf(self::ROUTE_TEMPLATE, $projectId),
        );
    }
}
