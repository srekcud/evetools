<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Project\IndustryProjectResource;
use App\ApiResource\Input\Industry\Project\CreateProjectInput;
use App\ApiResource\Input\Industry\Project\ProjectFees;
use App\Entity\IndustryProjectTemplate;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectTemplateRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Memory\ReadScopeMemory;
use App\Service\Industry\Project\CreateProjectData;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\PastedEfficiencyInventionDecryptor;
use App\Service\Industry\Project\ProjectProducerCharacters;
use App\Service\Industry\Project\ProjectSellStructures;
use App\Service\Industry\IndustryBlacklistService;
use App\Service\Industry\SalesFees\SellerSalesFeesResolver;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;

/**
 * @implements ProcessorInterface<CreateProjectInput, IndustryProjectResource>
 */
class CreateProjectProcessor implements ProcessorInterface
{
    private const float PERCENT_PER_RATE = 100.0;
    private const int FLOAT_NOISE_DECIMALS = 10;

    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryProjectService $projectService,
        private readonly IndustryProjectParticipantRepository $memberRepository,
        private readonly ProjectResourceMapper $mapper,
        private readonly InvTypeRepository $invTypeRepository,
        private readonly IndustryActivityProductRepository $activityProductRepository,
        private readonly SellerSalesFeesResolver $salesFeesResolver,
        private readonly IndustryProjectTemplateRepository $templateRepository,
        private readonly ProjectSellStructures $sellStructures,
        private readonly PastedEfficiencyInventionDecryptor $pastedEfficiencyDecryptor,
        private readonly ReadScopeMemory $memory,
        private readonly ProjectRawMaterialSafetyMargins $safetyMargins,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): IndustryProjectResource
    {
        $user = $this->authenticatedUser->require();

        assert($data instanceof CreateProjectInput);

        return $this->memory->within(fn (): IndustryProjectResource => $this->create($user, $data));
    }

    private function create(User $user, CreateProjectInput $data): IndustryProjectResource
    {
        if (empty($data->items)) {
            throw new BadRequestHttpException('At least one item is required');
        }

        // Resolve items with missing typeId (from bulk paste) by looking up the name in SDE
        $data->items = $this->resolveItemTypeIds($data->items);

        $resolvedGroupIds = array_values(array_unique([
            ...IndustryBlacklistService::resolveGroupIds($data->blacklistGroupIds, $data->blacklistCategoryKeys),
            ...$user->getIndustryBlacklistGroupIds(),
        ]));
        $blacklistTypeIds = array_values(array_unique([
            ...$data->blacklistTypeIds,
            ...$user->getIndustryBlacklistTypeIds(),
        ]));

        $sellerFees = $this->salesFeesResolver->forUser($user);
        $brokerFeePercent = $data->brokerFeePercent ?? (null === $sellerFees ? null : self::percentOf($sellerFees->brokerFeeRate));
        $salesTaxPercent = $data->salesTaxPercent ?? (null === $sellerFees ? null : self::percentOf($sellerFees->salesTaxRate));
        if ($brokerFeePercent !== null && $salesTaxPercent !== null) {
            ProjectFees::rejectEffectiveFeesAboveMaximum($brokerFeePercent, $salesTaxPercent);
        }

        $template = $this->resolveVisibleTemplate($user, $data->templateId);

        $excludesInvention = $data->excludesInvention ?? $template?->isExcludesInvention() ?? $user->isIndustryExcludeInvention();

        try {
            $projectData = new CreateProjectData(
                name: $data->name ?? '',
                items: $this->pastedEfficiencyDecryptor->resolve($user, $data->items, $excludesInvention),
                blacklistGroupIds: $resolvedGroupIds,
                blacklistTypeIds: $blacklistTypeIds,
                containerNames: $data->containerNames,
                lineRentalRatesOverride: $data->lineRentalRatesOverride,
                brokerFeePercent: $brokerFeePercent,
                salesTaxPercent: $salesTaxPercent,
                private: $data->private,
                personalUse: $data->personalUse,
                acceptsOutsideFavoriteSystem: $data->acceptsOutsideFavoriteSystem,
                minimumOutsideSaving: $data->minimumOutsideSaving,
                template: $template,
                excludesInvention: $excludesInvention,
                maxJobDurationDays: $data->maxJobDurationDays,
                rawMaterialSafetyMarginPercent: $data->rawMaterialSafetyMarginPercent,
                fixedRuns: $data->fixedRuns,
                producerCharacterIds: null === $data->producerCharacterIds ? null : ProjectProducerCharacters::chooseAmongTheCharactersOf($user, $data->producerCharacterIds),
                sellStructure: null === $data->sellStructureId ? $this->sellStructures->defaultFor($user) : $this->sellStructures->choose($user, $data->sellStructureId),
            );

            $project = $this->projectService->createProject($user, $projectData);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            throw new BadRequestHttpException($e->getMessage());
        }

        // Find the owner membership to pass to the mapper
        $ownerMembership = $this->memberRepository->findOneBy([
            'project' => $project,
            'user' => $user,
            'role' => ParticipantRole::Owner,
        ]);

        return $this->mapper->projectToResource($project, $ownerMembership, effectiveRawMaterialSafetyMarginPercent: $this->safetyMargins->effectivePercentOf($project));
    }

    private function resolveVisibleTemplate(User $user, ?string $templateId): ?IndustryProjectTemplate
    {
        if ($templateId === null) {
            return null;
        }

        foreach ($this->templateRepository->findVisibleTo($user) as $template) {
            if ((string) $template->getId() === $templateId) {
                return $template;
            }
        }

        throw new NotFoundHttpException('Template not found');
    }

    private static function percentOf(float $rate): float
    {
        return round($rate * self::PERCENT_PER_RATE, self::FLOAT_NOISE_DECIMALS);
    }

    /**
     * Resolve items where typeId is 0 (bulk paste) by looking up typeName in SDE.
     * Also validates that each resolved type has a manufacturing blueprint or reaction.
     *
     * @param list<array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int}> $items
     * @return list<array{typeId: int, typeName: string, meLevel: int, teLevel: int, runs: int}>
     */
    private function resolveItemTypeIds(array $items): array
    {
        $unresolvedNames = [];
        $typeByName = [];

        foreach ($items as $index => $item) {
            if ($item['typeId'] === 0 && !empty($item['typeName'])) {
                $name = trim($item['typeName']);
                if (!\array_key_exists($name, $typeByName)) {
                    $typeByName[$name] = $this->invTypeRepository->findOneByName($name);
                }
                $type = $typeByName[$name];

                if ($type === null) {
                    $unresolvedNames[] = $item['typeName'];
                    continue;
                }

                $items[$index]['typeId'] = $type->getTypeId();
                $items[$index]['typeName'] = $type->getTypeName();
            }
        }

        if (!empty($unresolvedNames)) {
            throw new BadRequestHttpException(sprintf(
                'Unknown item(s): %s. Check the spelling and try again.',
                implode(', ', $unresolvedNames),
            ));
        }

        // Validate that all items have a blueprint or reaction
        $noBlueprintNames = [];

        foreach ($items as $item) {
            $product = $this->activityProductRepository->findBlueprintForProduct($item['typeId'], 1)
                ?? $this->activityProductRepository->findBlueprintForProduct($item['typeId'], 11);

            if ($product === null) {
                $noBlueprintNames[] = $item['typeName'];
            }
        }

        if (!empty($noBlueprintNames)) {
            throw new BadRequestHttpException(sprintf(
                'No blueprint or reaction found for: %s. These items cannot be manufactured.',
                implode(', ', $noBlueprintNames),
            ));
        }

        return $items;
    }
}
