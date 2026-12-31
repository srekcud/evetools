<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CachedAsset;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryStockpileTarget;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoStockpile
{
    private const string STAGE_RAW_MATERIAL = 'raw_material';
    private const string STAGE_COMPONENT = 'component';
    private const string STAGE_FINAL_PRODUCT = 'final_product';
    private const string FINAL_JOB_GROUP = 'final';
    private const array STOCK_SHARE_CYCLE = [1.0, 0.6, 0.25, 0.0];
    private const float COMPONENT_STOCK_SHARE = 0.5;
    private const string HANGAR_FLAG = 'Hangar';
    private const string STATION_LOCATION_TYPE = 'other';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private DemoReference $reference,
    ) {
    }

    public function seed(DemoWorld $world, IndustryProject $project, int $productTypeId): void
    {
        $nextItemId = DemoCast::FIRST_PERSONAL_ASSET_ITEM_ID;
        foreach ($this->targetsOf($project) as $typeId => $target) {
            $this->entityManager->persist((new IndustryStockpileTarget())
                ->setUser($world->owner)
                ->setTypeId($typeId)
                ->setTypeName($this->reference->typeName($typeId))
                ->setTargetQuantity($target['quantity'])
                ->setStage($target['stage'])
                ->setSourceProductTypeId($productTypeId));

            $stockQuantity = (int) floor($target['quantity'] * $target['stockShare']);
            if ($stockQuantity > 0) {
                $this->entityManager->persist($this->stockAsset($world, $nextItemId++, $typeId, $stockQuantity));
            }
        }
        $this->entityManager->flush();
    }

    /**
     * @return array<int, array{quantity: int, stage: string, stockShare: float}>
     */
    private function targetsOf(IndustryProject $project): array
    {
        $targets = [];
        $materialIndex = 0;
        foreach ($project->getBomItems() as $line) {
            [$stage, $stockShare] = match (true) {
                !$line->isJob() => [self::STAGE_RAW_MATERIAL, self::STOCK_SHARE_CYCLE[$materialIndex++ % \count(self::STOCK_SHARE_CYCLE)]],
                $this->isFinalProduct($line) => [self::STAGE_FINAL_PRODUCT, 0.0],
                default => [self::STAGE_COMPONENT, self::COMPONENT_STOCK_SHARE],
            };
            $typeId = $line->getTypeId();
            $targets[$typeId] = [
                'quantity' => ($targets[$typeId]['quantity'] ?? 0) + $line->getRequiredQuantity(),
                'stage' => $stage,
                'stockShare' => $stockShare,
            ];
        }

        return $targets;
    }

    private function isFinalProduct(IndustryProjectBomLine $line): bool
    {
        return $line->getJobGroup() === self::FINAL_JOB_GROUP;
    }

    private function stockAsset(DemoWorld $world, int $itemId, int $typeId, int $quantity): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId($typeId)
            ->setTypeName($this->reference->typeName($typeId))
            ->setQuantity($quantity)
            ->setIsSingleton(false)
            ->setLocationId(DemoCast::ASSEMBLY_STRUCTURE_ID)
            ->setLocationName(DemoCast::ASSEMBLY_STRUCTURE_NAME)
            ->setLocationType(self::STATION_LOCATION_TYPE)
            ->setLocationFlag(self::HANGAR_FLAG)
            ->setSolarSystemId(DemoCast::SOLAR_SYSTEM_ID)
            ->setSolarSystemName(DemoCast::SOLAR_SYSTEM_NAME)
            ->setCharacter($world->character(0))
            ->setIsCorporationAsset(false);
    }
}
