<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectSourcingDecisionsResource;
use App\Industry\Application\DeliveredSourcingLine;
use App\Industry\Application\DeliveredSourcingPlanner;
use App\Industry\Application\PlannedProduction;
use App\Repository\CachedStructureRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\DeliveredSourcingPresenter;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\ProjectSourcingChoices;
use App\Service\Industry\Project\SlotHourPricingReader;
use App\Service\Memory\ReadScopeMemory;
use App\Service\TypeNameResolver;
use App\Service\UuidOrNotFound;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProviderInterface<ProjectSourcingDecisionsResource>
 */
final readonly class ProjectSourcingDecisionsProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IndustryProjectRepository $projectRepository,
        private ProjectAccessChecker $accessChecker,
        private IndustryProjectService $projectService,
        private ProjectSourcingChoices $choices,
        private DeliveredSourcingPlanner $planner,
        private CachedStructureRepository $cachedStructureRepository,
        private TypeNameResolver $typeNameResolver,
        private ReadScopeMemory $memory,
        private SlotHourPricingReader $slotHourPricingReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectSourcingDecisionsResource
    {
        return $this->memory->within(fn (): ProjectSourcingDecisionsResource => $this->read($uriVariables, $context));
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    private function read(array $uriVariables, array $context): ProjectSourcingDecisionsResource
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

        $this->accessChecker->assertAcceptedMember($user, $project);

        $owner = $project->getOwner();
        $request = $context['request'] ?? null;
        $buys = $this->choices->buysOf($project, $request?->query->getString('buy') ?? '', $request?->query->getString('build') ?? '');

        try {
            $slotHours = $this->slotHourPricingReader->read($user, $owner, $request?->query->getString('slotHourValue') ?? '');
        } catch (\InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }

        $marketStructureId = $user->getEffectiveMarketStructureId();
        try {
            $universe = $this->projectService->planWithPurchasesOf($project, $owner, []);
            $sourcing = $this->planner->plan(
                $universe,
                fn (array $boughtTypeIds): PlannedProduction => $this->projectService->planWithPurchasesOf($project, $owner, $boughtTypeIds),
                $this->projectService->favoriteSystemsOf($owner),
                $marketStructureId,
                null === $marketStructureId ? null : $this->cachedStructureRepository->findByStructureId($marketStructureId)?->getSolarSystemId(),
                array_values(array_map(static fn ($item): int => $item->getTypeId(), $project->getItems()->toArray())),
                $buys,
                $this->choices->marketsOf($project),
                $slotHours->pricing,
            );
        } catch (\RuntimeException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        $typeNames = $this->typeNameResolver->findNames(array_map(static fn (DeliveredSourcingLine $line): int => $line->typeId, $sourcing->lines));

        $resource = new ProjectSourcingDecisionsResource();
        $resource->id = $projectId;
        $resource->rows = array_map(
            static fn (DeliveredSourcingLine $line): array => DeliveredSourcingPresenter::rowOf($line, $typeNames[$line->typeId] ?? null),
            $sourcing->lines,
        );
        $resource->totals = DeliveredSourcingPresenter::totalsOf($sourcing);
        $resource->boughtTypeIds = $sourcing->boughtTypeIds;
        $resource->slotHourValue = $slotHours->valuePerHour();
        $resource->slotHourUnavailableReason = $slotHours->unavailableReason;

        return $resource;
    }
}
