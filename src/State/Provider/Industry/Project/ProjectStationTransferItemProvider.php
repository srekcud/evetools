<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectStationTransferResource;
use App\Repository\IndustryProjectRepository;
use App\Repository\IndustryProjectStationTransferRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\ProjectContainerReadings;
use App\Service\Industry\Project\Transfer\ProjectStationTransfers;
use App\Service\Industry\Project\Transfer\StationTransferReading;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\Project\ProjectStationTransferResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<ProjectStationTransferResource>
 */
final readonly class ProjectStationTransferItemProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IndustryProjectRepository $projectRepository,
        private IndustryProjectStationTransferRepository $transferRepository,
        private ProjectAccessChecker $accessChecker,
        private ProjectContainerReadings $containerReadings,
        private ProjectStationTransfers $transfers,
        private ProjectStationTransferResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectStationTransferResource
    {
        $user = $this->authenticatedUser->require();

        $project = $this->projectRepository->find(UuidOrNotFound::of($uriVariables['projectId'] ?? null, 'Project not found'));
        if (null === $project) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);

        $leg = $this->transferRepository->findOneByProjectAndId($project, UuidOrNotFound::of($uriVariables['id'] ?? null, 'Transfer not found'))
            ?? throw new NotFoundHttpException('Transfer not found');

        $readings = array_values(array_filter(
            $this->transfers->of($project, $this->containerReadings->byStation($project)),
            static fn (StationTransferReading $reading): bool => $reading->leg === $leg,
        ));

        return $this->mapper->toResources($project, $readings)[0] ?? throw new NotFoundHttpException('Transfer not found');
    }
}
