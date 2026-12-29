<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Entity\User;
use App\Enum\IndustryActivityType;
use App\Industry\Application\Decryptors;
use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\OwnedBlueprintUse;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\ProductionStructure;
use App\Industry\Domain\InventionOutcome;
use App\Industry\Domain\Runs;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Industry\InventionService;
use App\Service\Industry\PriceSource;
use App\Service\JitaMarketService;
use Doctrine\ORM\EntityManagerInterface;

class IndustryProjectService
{
    public const int MAX_BOM_LINES = ProjectBomBuilder::MAX_BOM_LINES;

    public function __construct(
        private readonly ProjectProductionPlanning $projectPlanning,
        private readonly ProjectBomBuilder $bomBuilder,
        private readonly InventionService $inventionService,
        private readonly Decryptors $decryptors,
        private readonly IndustryActivityProductRepository $activityProductRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function createProject(User $owner, CreateProjectData $data): IndustryProject
    {
        $project = new IndustryProject();
        $project->setOwner($owner);
        $project->setName($data->name !== '' ? $data->name : null);
        $project->setContainerNames($data->containerNames);
        $project->setLineRentalRatesOverride($data->lineRentalRatesOverride);
        $project->setBlacklistGroupIds($data->blacklistGroupIds);
        $project->setBlacklistTypeIds($data->blacklistTypeIds);
        $project->setBrokerFeePercent($data->brokerFeePercent);
        $project->setSalesTaxPercent($data->salesTaxPercent);
        $project->setPrivate($data->private);
        $project->setPersonalUse($data->personalUse);
        $project->setAcceptsOutsideFavoriteSystem($data->acceptsOutsideFavoriteSystem);
        $project->setExcludesInvention($data->excludesInvention);
        $project->setProducerCharacterIds($data->producerCharacterIds);
        $project->setMinimumOutsideSaving($data->minimumOutsideSaving);
        $project->setTemplate($data->template);
        $project->setSellStructure($data->sellStructure?->id, $data->sellStructure?->name);

        $project->enrolOwner();

        // Create project items
        foreach ($data->items as $index => $itemData) {
            $item = new IndustryProjectProduct();
            $item->setTypeId($itemData['typeId']);
            $item->setTypeName($itemData['typeName']);
            $item->setMeLevel($itemData['meLevel']);
            $item->setTeLevel($itemData['teLevel']);
            $item->setRuns($itemData['runs']);
            $item->setSortOrder($index);
            $inventionSourceTypeId = $itemData['inventionSourceTypeId'] ?? null;
            if (null !== $inventionSourceTypeId) {
                $this->assertIsARelicOf($itemData['typeId'], $inventionSourceTypeId);
                $item->setInventionSourceTypeId($inventionSourceTypeId);
            }
            $inventionDecryptorTypeId = $itemData['inventionDecryptorTypeId'] ?? null;
            if (null !== $inventionDecryptorTypeId) {
                $this->chooseInventionDecryptor($item, $inventionDecryptorTypeId, $data->excludesInvention);
            }
            $item->setIgnoredMeLevel($itemData['ignoredMeLevel'] ?? null);
            $item->setIgnoredTeLevel($itemData['ignoredTeLevel'] ?? null);
            $project->addItem($item);
        }

        $this->buildBom($project, $owner);

        $this->entityManager->persist($project);
        $this->entityManager->flush();

        return $project;
    }

    public static function bomPriceSource(): PriceSource
    {
        return PriceSource::jitaSellPercentile(JitaMarketService::CHEAPEST_PERCENTILE * PriceSource::PERCENT_PER_FRACTION);
    }

    public function buildBom(IndustryProject $project, User $owner, bool $refuseToDropWorkedLines = false): void
    {
        $this->bomBuilder->buildBom($project, $owner, $refuseToDropWorkedLines);
    }

    public function planOf(IndustryProject $project, User $owner): PlannedProduction
    {
        return $this->projectPlanning->planOf($project, $owner);
    }

    /**
     * @param array<int, int> $stockByTypeId
     */
    public function planWithIntermediateStockOf(IndustryProject $project, User $owner, array $stockByTypeId): PlannedProduction
    {
        return $this->projectPlanning->planWithIntermediateStockOf($project, $owner, $stockByTypeId);
    }

    /**
     * @param list<int> $boughtTypeIds types bought on top of the imposed purchases of the project groups, replacing the blacklisted types of the project
     */
    public function planWithPurchasesOf(IndustryProject $project, User $owner, array $boughtTypeIds): PlannedProduction
    {
        return $this->projectPlanning->planWithPurchasesOf($project, $owner, $boughtTypeIds);
    }

    /**
     * @return array<int, OwnedBlueprintUse> by product typeId
     */
    public function ownedBlueprintsOf(User $owner): array
    {
        return $this->projectPlanning->ownedBlueprintsOf($owner);
    }

    /**
     * @return list<ProductionStructure>
     */
    public function structuresOf(User $owner): array
    {
        return $this->projectPlanning->structuresOf($owner);
    }

    public function favoriteSystemsOf(User $owner): FavoriteSystems
    {
        return $this->projectPlanning->favoriteSystemsOf($owner);
    }

    private function chooseInventionDecryptor(IndustryProjectProduct $item, int $decryptorTypeId, bool $excludesInvention): void
    {
        if ($excludesInvention) {
            throw new \InvalidArgumentException(\sprintf('%s has no invention to decrypt: the invention is excluded.', $item->getTypeName()));
        }

        $invention = $this->inventionService->getInventionData($item->getTypeId(), $item->getInventionSourceTypeId())
            ?? throw new \InvalidArgumentException(\sprintf('%s has no invention: it has no decryptor.', $item->getTypeName()));
        $decryptor = $this->decryptors->ofType($decryptorTypeId)
            ?? throw new \InvalidArgumentException(\sprintf('Type %d is not a decryptor.', $decryptorTypeId));
        $outcome = InventionOutcome::of(new Runs($invention['baseRuns']), $decryptor);

        $item->setInventionDecryptorTypeId($decryptorTypeId);
        $item->setMeLevel($outcome->materialEfficiency->value);
        $item->setTeLevel($outcome->timeEfficiency->value);
    }

    private function assertIsARelicOf(int $productTypeId, int $relicTypeId): void
    {
        $invention = $this->inventionService->getInventionData($productTypeId, $relicTypeId)
            ?? throw new \InvalidArgumentException(\sprintf('Type %d is not invented from a relic.', $productTypeId));

        if (null !== $this->t1ProductTypeIdOf($invention['t1BlueprintTypeId'])) {
            throw new \InvalidArgumentException(\sprintf('Type %d is not a relic of product %d.', $relicTypeId, $productTypeId));
        }
    }

    private function t1ProductTypeIdOf(int $t1BlueprintTypeId): ?int
    {
        $manufacturing = IndustryActivityType::Manufacturing->value;
        $products = $this->activityProductRepository->findProductsForBlueprints([$t1BlueprintTypeId], [$manufacturing]);
        $product = $products[$t1BlueprintTypeId . '-' . $manufacturing] ?? null;

        return $product?->getProductTypeId();
    }
}
