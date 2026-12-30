<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectContainerStationResource;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\ProjectContainerStation;
use App\Service\Industry\Project\ProjectContainerStations;
use App\Service\Industry\Project\StationsAwaitingContainer;
use App\Service\UuidOrNotFound;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<ProjectContainerStationResource>
 */
final readonly class ProjectContainerStationsProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private ProjectContainerStations $stations,
        private StationsAwaitingContainer $stationsAwaitingContainer,
    ) {
    }

    /**
     * @return list<ProjectContainerStationResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $project = $this->projectRepository->find(UuidOrNotFound::of($uriVariables['projectId'] ?? null, 'Project not found'));
        if (null === $project) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);

        $awaitingLocationIds = [];
        foreach ($this->stationsAwaitingContainer->of($project) ?? [] as $awaitingStation) {
            if (null !== $awaitingStation->locationId) {
                $awaitingLocationIds[$awaitingStation->locationId] = true;
            }
        }

        return array_map(
            static fn (ProjectContainerStation $station): ProjectContainerStationResource => ProjectContainerStationResource::fromStation($station, null !== $station->locationId && isset($awaitingLocationIds[$station->locationId])),
            $this->stations->of($project),
        );
    }
}
