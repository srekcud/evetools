<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CachedAsset;
use App\Entity\IndustryProject;
use App\Service\Industry\Project\ProjectContainerStations;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoCorporationAssets
{
    private const int OFFICE_TYPE_ID = 27;
    private const string OFFICE_TYPE_NAME = 'Office';
    private const string OFFICE_FLAG = 'OfficeFolder';
    private const int CONTAINER_TYPE_ID = 17366;
    private const string CONTAINER_TYPE_NAME = 'Station Container';
    private const string HANGAR_FLAG = 'CorpSAG1';
    private const string HANGAR_NAME = 'Hangar 1';
    private const string CONTENT_FLAG = 'Unlocked';
    private const string OTHER_LOCATION_TYPE = 'other';
    private const string ITEM_LOCATION_TYPE = 'item';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ProjectContainerStations $containerStations,
        private DemoReference $reference,
    ) {
    }

    /**
     * @param array<int, int> $stockByTypeId quantity on site at the default assembly station, by type id
     */
    public function stockProjectContainers(IndustryProject $project, array $stockByTypeId): void
    {
        $nextItemId = DemoCast::FIRST_ASSET_ITEM_ID;
        foreach ($this->containerStations->of($project) as $station) {
            $locationId = $station->locationId;
            $containerName = $station->proposedNames[0] ?? null;
            if (null === $locationId || null === $containerName) {
                continue;
            }

            $project->placeContainerAt($containerName, $locationId);
            $office = $this->persist($this->asset($nextItemId++, self::OFFICE_TYPE_ID, self::OFFICE_TYPE_NAME, $locationId, $station->structureName, self::OTHER_LOCATION_TYPE, self::OFFICE_FLAG));
            $container = $this->persist($this->asset($nextItemId++, self::CONTAINER_TYPE_ID, self::CONTAINER_TYPE_NAME, $office->getItemId(), $station->structureName, self::ITEM_LOCATION_TYPE, self::HANGAR_FLAG)
                ->setItemName($containerName)
                ->setDivisionName(self::HANGAR_NAME));

            if (DemoCast::ASSEMBLY_STRUCTURE_ID !== $locationId) {
                continue;
            }
            foreach ($stockByTypeId as $typeId => $quantity) {
                $this->persist($this->asset($nextItemId++, $typeId, $this->reference->typeName($typeId), $container->getItemId(), $station->structureName, self::ITEM_LOCATION_TYPE, self::CONTENT_FLAG)
                    ->setQuantity($quantity)
                    ->setIsSingleton(false));
            }
        }
        $this->entityManager->flush();
    }

    private function asset(int $itemId, int $typeId, string $typeName, int $locationId, string $locationName, string $locationType, string $locationFlag): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId($typeId)
            ->setTypeName($typeName)
            ->setQuantity(1)
            ->setIsSingleton(true)
            ->setLocationId($locationId)
            ->setLocationName($locationName)
            ->setLocationType($locationType)
            ->setLocationFlag($locationFlag)
            ->setCorporationId(DemoCast::CORPORATION_ID)
            ->setIsCorporationAsset(true);
    }

    private function persist(CachedAsset $asset): CachedAsset
    {
        $this->entityManager->persist($asset);

        return $asset;
    }
}
