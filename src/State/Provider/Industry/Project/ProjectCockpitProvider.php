<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectCockpitResource;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\Action\LaunchJobGroupPresenter;
use App\Service\Industry\Project\Action\LaunchJobSplitter;
use App\Service\Industry\Project\CockpitNextAction;
use App\Service\Industry\Project\CockpitPhasePresenter;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\ProjectCockpit;
use App\Service\Industry\Project\ProjectCockpitCalculator;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectPriceAlert;
use App\Service\Industry\Project\ProjectPriceAlertReader;
use App\Service\Industry\Project\ProjectSettlementCalculator;
use App\Service\Industry\SellOrders\ProjectSellOrder;
use App\Service\Industry\SellOrders\ProjectSellOrdersReader;
use App\Service\UuidOrNotFound;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<ProjectCockpitResource>
 */
class ProjectCockpitProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryProjectRepository $projectRepository,
        private readonly ProjectAccessChecker $accessChecker,
        private readonly ProjectCockpitCalculator $calculator,
        private readonly ProjectCockpitInputFactory $inputFactory,
        private readonly ProjectPriceAlertReader $priceAlertReader,
        private readonly ProjectSellOrdersReader $sellOrdersReader,
        private readonly ProjectContainerFulfillment $containerFulfillment,
        private readonly ProjectSettlementCalculator $settlementCalculator,
        private readonly LaunchJobSplitter $launchJobSplitter,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectCockpitResource
    {
        $user = $this->authenticatedUser->require();

        $projectId = $uriVariables['projectId'] ?? null;
        if ($projectId === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $project = $this->projectRepository->find(UuidOrNotFound::of($projectId, 'Project not found'));
        if ($project === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);

        $settlement = $project->getStatus() === ProjectStatus::Completed ? $this->settlementCalculator->calculate($project) : null;
        $cockpit = $this->calculator->calculate($this->inputFactory->create($project, $user, $this->containerFulfillment->of($project), $settlement));

        return $this->mapToResource($project, $user, $cockpit, $this->priceAlertReader->of($project), $this->sellOrdersReader->undercutOrdersOf($project, $user));
    }

    /**
     * @param list<ProjectSellOrder> $undercutOrders
     */
    private function mapToResource(IndustryProject $project, User $user, ProjectCockpit $cockpit, ?ProjectPriceAlert $priceAlert, array $undercutOrders): ProjectCockpitResource
    {
        $resource = new ProjectCockpitResource();
        $resource->projectId = $project->getId()->toRfc4122();
        $resource->status = $cockpit->status->value;
        $resource->phases = CockpitPhasePresenter::of($cockpit->phases);
        $resource->nextAction = [
            'code' => $cockpit->nextAction->code,
            'blocked' => $cockpit->nextAction->blocked,
            'tab' => $cockpit->nextAction->tab,
            'targetStatus' => $cockpit->nextAction->targetStatus,
            'bomLineId' => $cockpit->nextAction->bomLineId,
            'typeId' => $cockpit->nextAction->typeId,
            'typeName' => $cockpit->nextAction->typeName,
            'quantity' => $cockpit->nextAction->quantity,
            'endsAt' => $cockpit->nextAction->endsAt?->format(\DATE_ATOM),
            'jobs' => $this->launchJobsOf($project, $user, $cockpit->nextAction),
        ];
        $resource->purchasesToDeliverCount = $cockpit->purchasesToDeliverCount;
        $resource->purchasesToDeliverUnknownCount = $cockpit->purchasesToDeliverUnknownCount;
        $resource->priceAlert = $priceAlert === null ? null : [
            'typeId' => $priceAlert->typeId,
            'typeName' => $priceAlert->typeName,
            'quantity' => $priceAlert->quantity,
            'jitaUnitPrice' => $priceAlert->jitaUnitPrice,
            'breakEvenPerUnit' => $priceAlert->breakEvenPerUnit,
            'gapPerUnit' => $priceAlert->gapPerUnit(),
        ];
        $resource->undercutOrders = array_map(static fn (ProjectSellOrder $order): array => $order->toArray(), $undercutOrders);

        return $resource;
    }

    /**
     * @return list<array{characterName: string|null, runs: int, count: int}>
     */
    private function launchJobsOf(IndustryProject $project, User $user, CockpitNextAction $nextAction): array
    {
        if ('launch_job' !== $nextAction->code || null === $nextAction->bomLineId || null === $nextAction->quantity) {
            return [];
        }

        $groups = $this->launchJobSplitter->splitsOf($project, $user, [$nextAction->bomLineId => $nextAction->quantity])[$nextAction->bomLineId] ?? [];

        return LaunchJobGroupPresenter::toArrays($groups);
    }
}
