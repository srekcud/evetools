<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Project\IndustryProjectResource;
use App\ApiResource\Input\Industry\Project\ProjectFees;
use App\ApiResource\Input\Industry\Project\UpdateProjectInput;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Exception\PlanComputationInProgress;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\CharacterActiveProject;
use App\Service\Industry\Project\LineReservationService;
use App\Service\Industry\Project\ProjectLaunchPriceFreezer;
use App\Service\Industry\IndustryBlacklistService;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectProducerCharacters;
use App\Service\Industry\Project\ProjectSellStructures;
use App\Service\Industry\Project\ProjectInventionDecryptorChoices;
use App\Service\Industry\Project\ProjectInventionInventorChoice;
use App\Service\Industry\Project\ProjectWorkStationChoices;
use App\Service\Mercure\MercurePublisherService;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use App\Service\Industry\Project\ProjectAccessChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Uid\Uuid;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;
use App\Industry\Domain\RawMaterialSafetyMargin;

/**
 * @implements ProcessorInterface<UpdateProjectInput, IndustryProjectResource>
 */
class UpdateProjectProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryProjectRepository $projectRepository,
        private readonly IndustryProjectParticipantRepository $memberRepository,
        private readonly ProjectAccessChecker $accessChecker,
        private readonly ProjectResourceMapper $mapper,
        private readonly EntityManagerInterface $entityManager,
        private readonly MercurePublisherService $mercurePublisher,
        private readonly IndustryProjectService $projectService,
        private readonly ProjectSellStructures $sellStructures,
        private readonly LineReservationService $lineReservations,
        private readonly ProjectLaunchPriceFreezer $launchPrices,
        private readonly CharacterActiveProject $characterActiveProject,
        private readonly ProjectRawMaterialSafetyMargins $safetyMargins,
        private readonly ?ProjectWorkStationChoices $workStationChoices = null,
        private readonly ?ProjectInventionDecryptorChoices $inventionDecryptorChoices = null,
        private readonly ?ProjectInventionInventorChoice $inventionInventorChoice = null,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): IndustryProjectResource
    {
        $user = $this->authenticatedUser->require();

        $project = $this->projectRepository->find(Uuid::fromString($uriVariables['id']));

        if ($project === null) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAdminOrOwner($user, $project);

        assert($data instanceof UpdateProjectInput);

        $oldStatus = $project->getStatus();
        $previousBrokerFeePercent = $project->getBrokerFeePercent();
        $previousSalesTaxPercent = $project->getSalesTaxPercent();

        $feesAreChanged = $data->brokerFeePercent !== null || $data->salesTaxPercent !== null;

        if ($feesAreChanged && $project->isCompleted()) {
            throw new BadRequestHttpException('Cannot change the fees of a completed project');
        }

        if ($feesAreChanged) {
            $effectiveBrokerFeePercent = $data->brokerFeePercent ?? $project->getBrokerFeePercent();
            $effectiveSalesTaxPercent = $data->salesTaxPercent ?? $project->getSalesTaxPercent();
            if ($effectiveBrokerFeePercent !== null && $effectiveSalesTaxPercent !== null) {
                ProjectFees::rejectEffectiveFeesAboveMaximum($effectiveBrokerFeePercent, $effectiveSalesTaxPercent);
            }
        }

        $this->changeTheBlacklist($project, $data);
        $this->changeTheInventionExclusion($project, $data);
        $this->changeTheSelectionPolicy($project, $data);
        $this->changeTheWorkStations($project, $data);
        $this->changeTheInventionDecryptors($project, $data);
        $this->changeTheInventionInventor($user, $project, $data);
        $this->changeTheSellStructure($user, $project, $data);
        $this->changeTheProducerCharacters($project, $data);
        $this->changeTheMaxJobDuration($project, $data);
        $this->changeTheRawMaterialSafetyMargin($project, $data);
        $this->changeTheFixedRuns($project, $data);

        if ($data->name !== null) {
            $project->rename($data->name);
        }

        if ($data->containerNames !== null) {
            $project->declareContainers($data->containerNames);
        }

        if ($data->notes !== null) {
            $project->writeNotes($data->notes);
        }

        if ($data->private !== null) {
            if ($data->private) {
                $project->makePrivate();
            } else {
                $project->share();
            }
        }

        if ($feesAreChanged) {
            $project->changeSaleSettings($project->getSaleSettings()->withFees(
                $data->brokerFeePercent ?? $project->getBrokerFeePercent(),
                $data->salesTaxPercent ?? $project->getSalesTaxPercent(),
            ));
        }

        if ($data->status !== null) {
            if ($project->isPlanComputing()) {
                throw new PlanComputationInProgress();
            }

            $currentStatus = $project->getStatus()->value;
            $newStatus = ProjectStatus::tryFrom($data->status);

            if (null === $newStatus) {
                throw new BadRequestHttpException(sprintf('Cannot transition from "%s" to "%s"', $currentStatus, $data->status));
            }

            try {
                $project->advanceTo($newStatus, new \DateTimeImmutable());
            } catch (\DomainException $refusal) {
                throw new BadRequestHttpException($refusal->getMessage(), $refusal);
            }

            if ($newStatus === ProjectStatus::InProgress) {
                $this->launchPrices->freeze($project);
            }

            if ($newStatus === ProjectStatus::Completed) {
                $this->lineReservations->releaseAllOfProject($project);
                $this->characterActiveProject->clearForProject($project);
            }
        }

        $project->markUpdated(new \DateTimeImmutable());
        $this->entityManager->flush();

        if ($oldStatus !== $project->getStatus()) {
            $this->mercurePublisher->publishGroupProjectEvent(
                $project->getId()->toRfc4122(),
                'status_changed',
                [
                    'oldStatus' => $oldStatus->value,
                    'newStatus' => $project->getStatus()->value,
                ],
            );
        }

        if ($previousBrokerFeePercent !== $project->getBrokerFeePercent() || $previousSalesTaxPercent !== $project->getSalesTaxPercent()) {
            $this->mercurePublisher->publishGroupProjectEvent(
                $project->getId()->toRfc4122(),
                'fees_updated',
                [
                    'brokerFeePercent' => $project->getBrokerFeePercent(),
                    'salesTaxPercent' => $project->getSalesTaxPercent(),
                    'previousBrokerFeePercent' => $previousBrokerFeePercent,
                    'previousSalesTaxPercent' => $previousSalesTaxPercent,
                ],
            );
        }

        $membership = $this->memberRepository->findOneBy([
            'project' => $project,
            'user' => $user,
        ]);

        return $this->mapper->projectToResource($project, $membership);
    }

    private function changeTheSellStructure(User $user, IndustryProject $project, UpdateProjectInput $data): void
    {
        if (null === $data->sellStructureId) {
            return;
        }

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('Cannot change the sell structure of a completed project');
        }

        try {
            $sellStructure = $this->sellStructures->choose($user, $data->sellStructureId);
        } catch (\InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage());
        }

        $project->changeSaleSettings($project->getSaleSettings()->sellingAt($sellStructure->id, $sellStructure->name));
    }

    private function changeTheProducerCharacters(IndustryProject $project, UpdateProjectInput $data): void
    {
        if (null === $data->producerCharacterIds) {
            return;
        }

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('Cannot change the producer characters of a completed project');
        }

        try {
            $project->changeProductionSettings($project->getProductionSettings()->withProducerCharacterIds(
                ProjectProducerCharacters::chooseAmongTheCharactersOf($project->getOwner(), $data->producerCharacterIds),
            ));
        } catch (\InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    private function changeTheMaxJobDuration(IndustryProject $project, UpdateProjectInput $data): void
    {
        if (!$data->sendsMaxJobDurationDays()) {
            return;
        }

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('The maximum job duration of a completed project cannot be changed');
        }

        $project->changeProductionSettings($project->getProductionSettings()->withMaxJobDurationDays($data->getMaxJobDurationDays()));
    }

    private function changeTheRawMaterialSafetyMargin(IndustryProject $project, UpdateProjectInput $data): void
    {
        if (!$data->sendsRawMaterialSafetyMarginPercent()) {
            return;
        }

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('The raw material safety margin of a completed project cannot be changed');
        }

        $percent = $data->getRawMaterialSafetyMarginPercent();
        $project->changeProductionSettings($project->getProductionSettings()->withRawMaterialSafetyMargin(null === $percent ? null : new RawMaterialSafetyMargin($percent)));
        $this->safetyMargins->applyTo($project);
    }

    private function changeTheFixedRuns(IndustryProject $project, UpdateProjectInput $data): void
    {
        if (null === $data->fixedRuns) {
            return;
        }

        $previousSettings = $project->getProductionSettings();
        if ($data->fixedRuns === $previousSettings->isFixedRuns()) {
            return;
        }

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('The fixed runs option of a completed project cannot be changed');
        }

        $project->changeProductionSettings($previousSettings->withFixedRuns($data->fixedRuns));

        try {
            $this->projectService->buildBom($project, $project->getOwner(), ProjectStatus::Draft !== $project->getStatus());
        } catch (\RuntimeException $e) {
            $project->changeProductionSettings($previousSettings);

            throw new BadRequestHttpException($e->getMessage());
        }
    }

    private function changeTheInventionExclusion(IndustryProject $project, UpdateProjectInput $data): void
    {
        if (null === $data->excludesInvention) {
            return;
        }

        if ($project->getStatus() !== ProjectStatus::Draft) {
            throw new BadRequestHttpException('The invention exclusion of a project can only be changed while it is a draft');
        }

        $previousSettings = $project->getProductionSettings();
        if ($data->excludesInvention === $previousSettings->isExcludesInvention()) {
            return;
        }

        $project->changeProductionSettings($previousSettings->withExcludesInvention($data->excludesInvention));

        try {
            $this->projectService->buildBom($project, $project->getOwner());
        } catch (\RuntimeException $e) {
            $project->changeProductionSettings($previousSettings);

            throw new BadRequestHttpException($e->getMessage());
        }
    }

    private function changeTheInventionDecryptors(IndustryProject $project, UpdateProjectInput $data): void
    {
        if (null === $data->inventionDecryptors) {
            return;
        }

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('The invention decryptor of a completed project cannot be changed');
        }

        $choices = $this->inventionDecryptorChoices ?? throw new \LogicException('Changing the invention decryptors needs the invention decryptor choices.');

        try {
            $choices->change($project, $data->inventionDecryptors);
        } catch (\InvalidArgumentException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }

    private function changeTheInventionInventor(User $user, IndustryProject $project, UpdateProjectInput $data): void
    {
        if (null === $data->inventionInventorCharacterId) {
            return;
        }

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('The invention inventor of a completed project cannot be changed');
        }

        $choice = $this->inventionInventorChoice ?? throw new \LogicException('Changing the invention inventor needs the invention inventor choice.');

        try {
            $choice->change($project, $user, $data->inventionInventorCharacterId);
        } catch (\InvalidArgumentException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }

    private function changeTheWorkStations(IndustryProject $project, UpdateProjectInput $data): void
    {
        if (null === $data->workStations) {
            return;
        }

        $workStationChoices = $this->workStationChoices ?? throw new \LogicException('Changing the work stations needs the work station choices.');

        try {
            $workStationChoices->change($project, $data->workStations);
        } catch (\InvalidArgumentException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }
    }

    private function changeTheSelectionPolicy(IndustryProject $project, UpdateProjectInput $data): void
    {
        if ($data->acceptsOutsideFavoriteSystem === null && $data->minimumOutsideSaving === null) {
            return;
        }

        if ($project->isCompleted()) {
            throw new BadRequestHttpException('The structure policy of a completed project cannot be changed');
        }

        $previousSettings = $project->getProductionSettings();
        $previousAcceptsOutside = $previousSettings->isAcceptsOutsideFavoriteSystem();
        $previousMinimumSaving = $previousSettings->getMinimumOutsideSaving();
        $acceptsOutside = $data->acceptsOutsideFavoriteSystem ?? $previousAcceptsOutside;
        $minimumSaving = $data->minimumOutsideSaving ?? $previousMinimumSaving;

        if ($acceptsOutside === $previousAcceptsOutside && $minimumSaving === $previousMinimumSaving) {
            return;
        }

        $project->changeProductionSettings(
            $previousSettings->withAcceptsOutsideFavoriteSystem($acceptsOutside)->withMinimumOutsideSaving($minimumSaving),
        );

        try {
            $this->projectService->buildBom($project, $project->getOwner(), refuseToDropWorkedLines: $project->getStatus() !== ProjectStatus::Draft);
        } catch (\RuntimeException $e) {
            $project->changeProductionSettings($previousSettings);

            throw new BadRequestHttpException($e->getMessage());
        }
    }

    private function changeTheBlacklist(IndustryProject $project, UpdateProjectInput $data): void
    {
        $groupsAreSent = $data->blacklistGroupIds !== null || $data->blacklistCategoryKeys !== null;
        $typesAreSent = $data->blacklistTypeIds !== null;

        if (!$groupsAreSent && !$typesAreSent) {
            return;
        }

        $isDraft = $project->getStatus() === ProjectStatus::Draft;

        if ($project->isCompleted() && !$groupsAreSent) {
            throw new BadRequestHttpException('The blacklist of a completed project cannot be changed');
        }

        if (!$isDraft && $groupsAreSent) {
            throw new BadRequestHttpException('The blacklist of a project can only be changed while it is a draft');
        }

        $previousSettings = $project->getProductionSettings();
        $previousGroupIds = $previousSettings->getBlacklistGroupIds();
        $previousTypeIds = $previousSettings->getBlacklistTypeIds();

        $resolvedGroupIds = $groupsAreSent
            ? IndustryBlacklistService::resolveGroupIds($data->blacklistGroupIds ?? [], $data->blacklistCategoryKeys ?? [])
            : $previousGroupIds;
        $sentTypeIds = $data->blacklistTypeIds ?? $previousTypeIds;

        if (IndustryBlacklistService::isSameSet($resolvedGroupIds, $previousGroupIds)
            && IndustryBlacklistService::isSameSet($sentTypeIds, $previousTypeIds)) {
            return;
        }

        $changedSettings = $previousSettings;
        if ($groupsAreSent) {
            $changedSettings = $changedSettings->withBlacklistGroupIds($resolvedGroupIds);
        }

        if ($data->blacklistTypeIds !== null) {
            $changedSettings = $changedSettings->withBlacklistTypeIds($data->blacklistTypeIds);
        }

        $project->changeProductionSettings($changedSettings);

        try {
            $this->projectService->buildBom($project, $project->getOwner(), refuseToDropWorkedLines: !$isDraft);
        } catch (\RuntimeException $e) {
            $project->changeProductionSettings($previousSettings);

            throw new BadRequestHttpException($e->getMessage());
        }
    }
}
