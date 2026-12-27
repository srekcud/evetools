<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\ProjectMineralPlanResource;
use App\Constant\EveConstants;
use App\Entity\ReprocessingProfile;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Industry\Application\MaterialToSource;
use App\Industry\Application\OreMixPlan;
use App\Industry\Application\OreMixPlanner;
use App\Industry\Application\OreMixUnavailableReason;
use App\Repository\CachedStructureRepository;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectRepository;
use App\Repository\ReprocessingProfileRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\MaterialsToSourceFactory;
use App\Service\Industry\Project\MineralPlanPresenter;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Service\Mining\OreFamilyYields;
use App\Service\UuidOrNotFound;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProviderInterface<ProjectMineralPlanResource>
 */
final readonly class ProjectMineralPlanProvider implements ProviderInterface
{
    private const string REFINERY_TAX_PARAMETER = 'refineryTaxPercent';
    private const float MAX_REFINERY_TAX_PERCENT = 100.0;
    private const string PROFILE_MISSING = 'profile_missing';
    private const string PROFILE_FAILED = 'profile_failed';
    private const string PROFILE_LEVELS_UNKNOWN = 'profile_levels_unknown';

    public function __construct(
        private Security $security,
        private RequestStack $requestStack,
        private IndustryProjectRepository $projectRepository,
        private IndustryProjectBomLineRepository $bomLineRepository,
        private ProjectAccessChecker $accessChecker,
        private IndustryProjectService $projectService,
        private ProjectJobMaterialNeedsLoader $needsLoader,
        private ProjectContainerFulfillment $containerFulfillment,
        private CachedStructureRepository $cachedStructureRepository,
        private ReprocessingProfileRepository $profileRepository,
        private OreFamilyYields $oreFamilyYields,
        private OreMixPlanner $planner,
        private InvTypeRepository $invTypeRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProjectMineralPlanResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

        $projectId = $uriVariables['projectId'] ?? null;
        if (null === $projectId) {
            throw new NotFoundHttpException('Project not found');
        }

        $project = $this->projectRepository->find(UuidOrNotFound::of($projectId, 'Project not found'));
        if (null === $project) {
            throw new NotFoundHttpException('Project not found');
        }

        $this->accessChecker->assertAcceptedMember($user, $project);
        $refineryTaxPercent = $this->refineryTaxPercentOfRequest();

        $owner = $project->getOwner();
        try {
            $planned = $this->projectService->planOf($project, $owner);
        } catch (\RuntimeException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        $bomLines = $this->bomLineRepository->findBy(['project' => $project]);
        $fulfillments = $this->containerFulfillment->ofWithJobMaterialNeeds($project, $bomLines, $this->needsLoader->ofPlan($project, $bomLines, $planned->plan));
        $minerals = $this->mineralsOf(MaterialsToSourceFactory::of($bomLines, $planned->plan, $fulfillments));

        $structureId = $user->getEffectiveMarketStructureId();
        $profile = $this->profileRepository->findOneBy(['user' => $user]);
        $plan = $this->planner->plan(
            $minerals,
            $structureId,
            $this->projectService->favoriteSystemsOf($owner),
            null === $structureId ? null : $this->cachedStructureRepository->findByStructureId($structureId)?->getSolarSystemId(),
            null === $profile ? [] : $this->oreFamilyYields->forProfile($profile),
            $refineryTaxPercent,
        );

        return $this->resourceOf($projectId, $project->getMineralPlan()->value, $plan, $profile, $fulfillments->isConsumptionUnknown());
    }

    private function resourceOf(string $projectId, string $choice, OreMixPlan $plan, ?ReprocessingProfile $profile, bool $startedJobConsumptionUnknown): ProjectMineralPlanResource
    {
        $typeIds = $plan->unknownFamilySkillTypeIds;
        if (null !== $plan->oreMix) {
            foreach ([...$plan->oreMix->direct, ...$plan->oreMix->surplus] as $line) {
                $typeIds[] = $line->typeId;
            }
        }
        $typeNames = array_map(
            static fn (InvType $type): string => $type->getTypeName(),
            [] === $typeIds ? [] : $this->invTypeRepository->findByTypeIds($typeIds),
        );

        $resource = new ProjectMineralPlanResource();
        $resource->id = $projectId;
        $resource->choice = $choice;
        $resource->startedJobConsumptionUnknown = $startedJobConsumptionUnknown;
        $resource->minerals = MineralPlanPresenter::mineralsOf($plan->minerals);
        $resource->oreMix = null === $plan->oreMix ? null : MineralPlanPresenter::oreMixOf($plan->oreMix, $typeNames);
        $resource->unavailableReason = $this->unavailableReasonOf($plan->unavailableReason, $profile);
        $resource->unpricedOreCount = $plan->unpricedOreCount;
        $resource->unknownFamilies = MineralPlanPresenter::unknownFamiliesOf($plan->unknownFamilySkillTypeIds, $typeNames);

        return $resource;
    }

    private function unavailableReasonOf(?OreMixUnavailableReason $reason, ?ReprocessingProfile $profile): ?string
    {
        if (OreMixUnavailableReason::NoKnownYield !== $reason) {
            return $reason?->value;
        }

        return match (true) {
            null === $profile => self::PROFILE_MISSING,
            null !== $profile->getFailure() => self::PROFILE_FAILED,
            default => self::PROFILE_LEVELS_UNKNOWN,
        };
    }

    /**
     * @param list<MaterialToSource> $materials
     *
     * @return list<MaterialToSource>
     */
    private function mineralsOf(array $materials): array
    {
        if ([] === $materials) {
            return [];
        }

        $types = $this->invTypeRepository->findByTypeIds(array_map(static fn (MaterialToSource $material): int => $material->typeId, $materials));

        return array_values(array_filter(
            $materials,
            static fn (MaterialToSource $material): bool => isset($types[$material->typeId]) && EveConstants::MINERAL_GROUP_ID === $types[$material->typeId]->getGroup()->getGroupId(),
        ));
    }

    private function refineryTaxPercentOfRequest(): ?float
    {
        $query = $this->requestStack->getCurrentRequest()?->query;
        if (null === $query || !$query->has(self::REFINERY_TAX_PARAMETER)) {
            return null;
        }

        $percent = filter_var($query->get(self::REFINERY_TAX_PARAMETER), FILTER_VALIDATE_FLOAT);
        if (false === $percent || $percent < 0.0 || $percent > self::MAX_REFINERY_TAX_PERCENT) {
            throw new BadRequestHttpException(\sprintf('%s must be a number between 0 and 100.', self::REFINERY_TAX_PARAMETER));
        }

        return $percent;
    }
}
