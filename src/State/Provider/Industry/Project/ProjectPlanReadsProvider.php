<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectPlanReadsResource;
use App\ApiResource\Industry\Project\ProjectSourcingDecisionsResource;
use App\ApiResource\Industry\Project\ProjectStationQuantitiesResource;
use App\ApiResource\Industry\Project\ProjectTransportLegsResource;
use App\ApiResource\Industry\Project\ProjectWorkStationsResource;
use App\Entity\User;
use App\Enum\ProjectPlanPart;
use App\Repository\IndustryProjectRepository;
use App\Service\Memory\ReadScopeMemory;
use App\Service\UuidOrNotFound;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProviderInterface<ProjectPlanReadsResource>
 */
final readonly class ProjectPlanReadsProvider implements ProviderInterface
{
    private const int MIN_STATIONS_FOR_TRANSPORT = 2;

    /**
     * @param ProviderInterface<ProjectWorkStationsResource> $workStations
     * @param ProviderInterface<ProjectSourcingDecisionsResource> $sourcingDecisions
     * @param ProviderInterface<ProjectStationQuantitiesResource> $stationQuantities
     * @param ProviderInterface<ProjectTransportLegsResource> $transportLegs
     */
    public function __construct(
        private Security $security,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private ReadScopeMemory $memory,
        #[Autowire(service: ProjectWorkStationsProvider::class)]
        private ProviderInterface $workStations,
        #[Autowire(service: ProjectSourcingDecisionsProvider::class)]
        private ProviderInterface $sourcingDecisions,
        #[Autowire(service: ProjectStationQuantitiesProvider::class)]
        private ProviderInterface $stationQuantities,
        #[Autowire(service: ProjectTransportLegsProvider::class)]
        private ProviderInterface $transportLegs,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectPlanReadsResource
    {
        $request = $context['request'] ?? null;

        return $this->memory->within(fn (): ProjectPlanReadsResource => $this->read($operation, $uriVariables, $request));
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    private function read(Operation $operation, array $uriVariables, ?Request $request): ProjectPlanReadsResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

        $project = $this->projectRepository->find(UuidOrNotFound::of($uriVariables['projectId'] ?? null, 'Project not found'));
        if (null === $project) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);

        $parts = $this->partsAskedBy($request);
        $resource = new ProjectPlanReadsResource();
        $resource->id = $project->getId()->toRfc4122();
        $resource->errors = new \ArrayObject();

        if (\in_array(ProjectPlanPart::WorkStations, $parts, true)) {
            $resource->workStations = $this->partOrError($resource, ProjectPlanPart::WorkStations, $this->workStations, $operation, $uriVariables);
        }
        if (\in_array(ProjectPlanPart::SourcingDecisions, $parts, true)) {
            $resource->sourcingDecisions = $this->partOrError($resource, ProjectPlanPart::SourcingDecisions, $this->sourcingDecisions, $operation, $uriVariables);
        }
        if (\in_array(ProjectPlanPart::StationQuantities, $parts, true)) {
            $resource->stationQuantities = $this->rowsOf($this->stationQuantities->provide($operation, $uriVariables, []));
        }
        if (\in_array(ProjectPlanPart::TransportLegs, $parts, true) && $this->hasHaulsToRead($resource->stationQuantities)) {
            $resource->transportLegs = $this->bodyOf($this->transportLegs->provide($operation, $uriVariables, []));
        }

        return $resource;
    }

    /**
     * @return list<ProjectPlanPart>
     */
    private function partsAskedBy(?Request $request): array
    {
        if (null === $request || !$request->query->has('parts')) {
            return ProjectPlanPart::cases();
        }

        return array_map(
            static fn (string $name): ProjectPlanPart => ProjectPlanPart::tryFrom($name)
                ?? throw new BadRequestHttpException(\sprintf('Unknown plan part "%s"', $name)),
            explode(',', $request->query->getString('parts')),
        );
    }

    /**
     * @param ProviderInterface<ProjectWorkStationsResource>|ProviderInterface<ProjectSourcingDecisionsResource> $provider
     * @param array<string, mixed> $uriVariables
     * @return array<string, mixed>|null
     */
    private function partOrError(ProjectPlanReadsResource $resource, ProjectPlanPart $part, ProviderInterface $provider, Operation $operation, array $uriVariables): ?array
    {
        try {
            return $this->bodyOf($provider->provide($operation, $uriVariables, []));
        } catch (UnprocessableEntityHttpException $e) {
            $resource->errors[$part->value] = $e->getMessage();

            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyOf(mixed $part): array
    {
        if (!\is_object($part)) {
            throw new \LogicException('A part of the plan reads is expected to be a resource.');
        }

        return get_object_vars($part);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rowsOf(mixed $part): array
    {
        if (!\is_array($part)) {
            throw new \LogicException('A part of the plan reads is expected to be a collection.');
        }

        return array_map($this->bodyOf(...), array_values($part));
    }

    /**
     * @param list<array<string, mixed>>|null $stationQuantities
     */
    private function hasHaulsToRead(?array $stationQuantities): bool
    {
        if (null === $stationQuantities) {
            return true;
        }

        $locationIds = [];
        foreach ($stationQuantities as $typeQuantities) {
            foreach ($typeQuantities['stations'] ?? [] as $station) {
                if (null !== $station['locationId']) {
                    $locationIds[$station['locationId']] = true;
                }
            }
        }

        return \count($locationIds) >= self::MIN_STATIONS_FOR_TRANSPORT;
    }
}
