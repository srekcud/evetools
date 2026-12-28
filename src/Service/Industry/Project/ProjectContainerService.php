<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\ApiResource\Industry\Project\ProjectContainerVerificationResource;
use App\Constant\EveConstants;
use App\Entity\CachedAsset;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContainer;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\CorpAssetVisibilityRepository;
use App\Repository\IndustryProjectBomLineRepository;
use App\Service\Assets\VisibleCorporationAssetsFinder;
use App\Service\ESI\CorporationDirectorAccess;

class ProjectContainerService
{
    private const string STATUS_VERIFIED = 'verified';
    private const string STATUS_PARTIAL = 'partial';
    private const string STATUS_MISSING = 'missing';
    public const string STATUS_CONTAINER_NOT_FOUND = 'container_not_found';
    public const string STATUS_CONTAINER_IN_HIDDEN_DIVISION = 'container_in_hidden_division';
    public const string STATUS_CORPORATION_ASSETS_STALE = 'corporation_assets_stale';
    private const string STATUS_UNKNOWN = 'unknown';

    public const string REASON_OWNER_WITHOUT_CORPORATION = 'owner_without_corporation';
    private const string REASON_CORPORATION_ASSETS_NOT_SYNCED = 'corporation_assets_not_synced';
    private const string REASON_NO_VISIBLE_DIVISION = 'no_visible_division';
    private const string REASON_NO_DIRECTOR = 'no_director';
    private const string REASON_JOB_CONSUMPTION_UNKNOWN = 'job_consumption_unknown';
    public const string REASON_NO_CONTAINER_NAME = 'no_container_name';

    private const int UNRESOLVED_STATION_KEY = 0;

    private const string CORPORATION_ASSETS_STALE_AFTER = 'PT48H';
    private const array CORPORATION_DIVISION_NUMBERS = [1, 2, 3, 4, 5, 6, 7];

    public function __construct(
        private readonly VisibleCorporationAssetsFinder $visibleAssetsFinder,
        private readonly IndustryProjectBomLineRepository $bomItemRepository,
        private readonly CachedAssetRepository $cachedAssetRepository,
        private readonly CorpAssetVisibilityRepository $visibilityRepository,
        private readonly CorporationDirectorAccess $directorAccess,
        private readonly StartedJobConsumptionReader $consumptionReader,
    ) {
    }

    /**
     * Verify corp container contents against project BOM materials.
     *
     * Looks for named containers in corp assets, then checks quantities
     * of each material BOM item against what's inside those containers.
     *
     * @return ProjectContainerVerificationResource[]
     */
    public function verifyContainer(IndustryProject $project): array
    {
        $materialItems = [
            ...$this->bomItemRepository->findMaterialsByProject($project),
            ...$this->bomItemRepository->findComponentJobsByProject($project),
        ];
        $containerNames = $project->getContainerNames();

        if ($materialItems === [] || $containerNames === []) {
            return [];
        }

        $owner = $project->getOwner();
        $corporationId = $owner->getCorporationId();

        if ($corporationId === null) {
            return $this->buildAllUnknown($materialItems, self::REASON_OWNER_WITHOUT_CORPORATION, null);
        }

        $assetsSyncedAt = $this->cachedAssetRepository->lastCachedAtOfCorporationAssets($corporationId);

        $unavailabilityReason = $this->unavailabilityReason($corporationId, $owner);
        if ($unavailabilityReason !== null) {
            return $this->buildAllUnknown($materialItems, $unavailabilityReason, $assetsSyncedAt);
        }

        $visibleAssets = $this->visibleAssetsFinder->findVisibleNamedContainers($corporationId, $containerNames, $owner);
        $named = $this->walkNamedContainers($visibleAssets, $containerNames);

        if ($named === null) {
            return $this->buildAllContainerNotFound(
                $materialItems,
                $this->notFoundStatusOf($corporationId, $containerNames, $owner, $assetsSyncedAt),
                $assetsSyncedAt,
                $containerNames,
            );
        }

        $startedJobConsumption = $this->consumptionReader->of($project);
        return $this->buildVerificationResults(
            $materialItems,
            $this->quantitiesOf($named['contents']),
            $startedJobConsumption,
            $assetsSyncedAt,
            $named['missingContainerNames'],
            $this->stockStationsByType($visibleAssets, $named['rootItemIds'], $corporationId),
        );
    }

    /**
     * @param CachedAsset[] $visibleAssets
     * @param list<int> $rootItemIds
     *
     * @return array<int, list<array{locationId: ?int, stationName: ?string, quantity: int}>> by type id
     */
    private function stockStationsByType(array $visibleAssets, array $rootItemIds, int $corporationId): array
    {
        $stations = new AssetStations($visibleAssets, $this->cachedAssetRepository, $corporationId);
        $assetsByItemId = [];
        foreach ($visibleAssets as $asset) {
            $assetsByItemId[$asset->getItemId()] = $asset;
        }

        $rootItemIdsByStation = [];
        $stationsByKey = [];
        foreach ($rootItemIds as $rootItemId) {
            $station = $stations->locationOf($assetsByItemId[$rootItemId]);
            $stationKey = null === $station ? self::UNRESOLVED_STATION_KEY : $station->locationId;
            $stationsByKey[$stationKey] = $station;
            $rootItemIdsByStation[$stationKey][] = $rootItemId;
        }

        $stockByType = [];
        foreach ($rootItemIdsByStation as $stationKey => $stationRootItemIds) {
            $station = $stationsByKey[$stationKey];
            foreach ($this->quantitiesOf($this->contentsOfContainers($visibleAssets, $stationRootItemIds)) as $typeId => $quantity) {
                $stockByType[$typeId][] = ['locationId' => $station?->locationId, 'stationName' => $station?->name, 'quantity' => $quantity];
            }
        }

        foreach ($stockByType as $typeId => $stock) {
            usort($stock, static fn (array $left, array $right): int => [null === $left['locationId'], $left['stationName'], $left['locationId']] <=> [null === $right['locationId'], $right['stationName'], $right['locationId']]);
            $stockByType[$typeId] = $stock;
        }

        return $stockByType;
    }

    /**
     * @param list<int> $lookupItemIds
     */
    public function containerScopeOf(IndustryProject $project, array $lookupItemIds = []): ProjectContainerScope
    {
        $owner = $project->getOwner();
        $corporationId = $owner->getCorporationId();

        if ($corporationId === null) {
            return new ProjectContainerScope(self::REASON_OWNER_WITHOUT_CORPORATION);
        }

        $unavailabilityReason = $this->unavailabilityReason($corporationId, $owner);
        if ($unavailabilityReason !== null) {
            return new ProjectContainerScope($unavailabilityReason);
        }

        $containerNames = $project->getContainerNames();
        $namedAssets = $containerNames === [] ? [] : $this->visibleAssetsFinder->findVisibleNamedContainers($corporationId, $containerNames, $owner);
        $visibleAssetsByItemId = $this->visibleAssetsFinder->findVisibleByItemIds($corporationId, $lookupItemIds, $owner);
        foreach ($namedAssets as $asset) {
            $visibleAssetsByItemId[$asset->getItemId()] = $asset;
        }

        $containerNames = $project->getContainerNames();
        if ($containerNames === []) {
            return new ProjectContainerScope(self::REASON_NO_CONTAINER_NAME, [], $visibleAssetsByItemId);
        }

        $named = $this->walkNamedContainers($namedAssets, $containerNames);
        if ($named === null) {
            return new ProjectContainerScope(self::STATUS_CONTAINER_NOT_FOUND, [], $visibleAssetsByItemId, $containerNames);
        }

        $containerItemIds = $named['rootItemIds'];
        foreach ($named['contents'] as $content) {
            $containerItemIds[] = $content->getItemId();
        }

        return new ProjectContainerScope(null, array_values(array_unique($containerItemIds)), $visibleAssetsByItemId, $named['missingContainerNames']);
    }

    public function containerStockOf(IndustryProject $project): ProjectContainerStock
    {
        $containerNames = $project->getContainerNames();
        if ($containerNames === []) {
            return new ProjectContainerStock(self::REASON_NO_CONTAINER_NAME);
        }

        $owner = $project->getOwner();
        $corporationId = $owner->getCorporationId();
        if ($corporationId === null) {
            return new ProjectContainerStock(self::REASON_OWNER_WITHOUT_CORPORATION);
        }

        $unavailabilityReason = $this->unavailabilityReason($corporationId, $owner);
        if ($unavailabilityReason !== null) {
            return new ProjectContainerStock($unavailabilityReason);
        }

        $named = $this->walkNamedContainers($this->visibleAssetsFinder->findVisibleNamedContainers($corporationId, $containerNames, $owner), $containerNames);
        if ($named === null) {
            return new ProjectContainerStock(self::STATUS_CONTAINER_NOT_FOUND, [], [], $containerNames);
        }

        $subContainerItemIds = [];
        foreach ($named['contents'] as $content) {
            $subContainerItemIds[$content->getLocationId()] = true;
        }

        $quantities = [];
        $contentItemIds = [];
        foreach ($named['contents'] as $content) {
            $contentItemIds[] = $content->getItemId();
            if (isset($subContainerItemIds[$content->getItemId()])) {
                continue;
            }

            $typeId = $content->getTypeId();
            $quantities[$typeId] = isset($quantities[$typeId]) ? $quantities[$typeId] + $content->getQuantity() : $content->getQuantity();
        }

        return new ProjectContainerStock(null, $quantities, $contentItemIds, $named['missingContainerNames']);
    }

    public function unavailabilityReasonOf(IndustryProject $project): ?string
    {
        $owner = $project->getOwner();
        $corporationId = $owner->getCorporationId();
        if ($corporationId === null) {
            return self::REASON_OWNER_WITHOUT_CORPORATION;
        }

        return $this->unavailabilityReason($corporationId, $owner);
    }

    public function unavailabilityReasonOfUser(User $user): ?string
    {
        $corporationId = $user->getCorporationId();
        if ($corporationId === null) {
            return self::REASON_OWNER_WITHOUT_CORPORATION;
        }

        return $this->unavailabilityReason($corporationId, $user);
    }

    public function areCorporationAssetsStale(?\DateTimeImmutable $assetsSyncedAt): bool
    {
        $staleBefore = (new \DateTimeImmutable())->sub(new \DateInterval(self::CORPORATION_ASSETS_STALE_AFTER));

        return $assetsSyncedAt !== null && $assetsSyncedAt < $staleBefore;
    }

    public function notFoundReasonOf(IndustryProject $project, string $containerName): string
    {
        $owner = $project->getOwner();
        $corporationId = $owner->getCorporationId();
        if ($corporationId === null) {
            return self::REASON_OWNER_WITHOUT_CORPORATION;
        }

        return $this->notFoundStatusOf(
            $corporationId,
            [$containerName],
            $owner,
            $this->cachedAssetRepository->lastCachedAtOfCorporationAssets($corporationId),
        );
    }

    /**
     * Everything stored inside the given containers, sub-containers included, each asset once.
     *
     * @param CachedAsset[] $visibleAssets
     * @param list<int> $rootItemIds
     *
     * @return list<CachedAsset>
     */
    public function contentsOfContainers(array $visibleAssets, array $rootItemIds): array
    {
        $assetsByLocationId = [];
        foreach ($visibleAssets as $asset) {
            $assetsByLocationId[$asset->getLocationId()][] = $asset;
        }

        $pendingContainerItemIds = $rootItemIds;
        $contents = [];
        $countedItemIds = [];

        while ($pendingContainerItemIds !== []) {
            $containerItemId = array_pop($pendingContainerItemIds);

            foreach ($assetsByLocationId[$containerItemId] ?? [] as $content) {
                if (isset($countedItemIds[$content->getItemId()])) {
                    continue;
                }

                $countedItemIds[$content->getItemId()] = true;
                $contents[] = $content;
                $pendingContainerItemIds[] = $content->getItemId();
            }
        }

        return $contents;
    }

    /**
     * @param list<string> $containerNames
     */
    private function notFoundStatusOf(int $corporationId, array $containerNames, User $owner, ?\DateTimeImmutable $assetsSyncedAt): string
    {
        if ($this->isNamedInAHiddenDivision($corporationId, $containerNames, $owner)) {
            return self::STATUS_CONTAINER_IN_HIDDEN_DIVISION;
        }

        if ($this->areCorporationAssetsStale($assetsSyncedAt)) {
            return self::STATUS_CORPORATION_ASSETS_STALE;
        }

        return self::STATUS_CONTAINER_NOT_FOUND;
    }

    /**
     * @param list<string> $containerNames
     */
    private function isNamedInAHiddenDivision(int $corporationId, array $containerNames, User $owner): bool
    {
        $visibility = $this->visibilityRepository->findByCorporationId($corporationId);
        if ($visibility === null) {
            return false;
        }

        $hiddenDivisions = array_values(array_diff(self::CORPORATION_DIVISION_NUMBERS, $visibility->divisionsVisibleTo($owner)));
        if ($hiddenDivisions === []) {
            return false;
        }

        $wantedKeys = array_map(IndustryProjectContainer::keyOf(...), $containerNames);
        foreach ($this->visibleAssetsFinder->findNamedContainersInDivisions($corporationId, $containerNames, $hiddenDivisions) as $asset) {
            $itemName = $asset->getItemName();
            if ($itemName !== null && \in_array(IndustryProjectContainer::keyOf($itemName), $wantedKeys, true)) {
                return true;
            }
        }

        return false;
    }

    private function unavailabilityReason(int $corporationId, User $owner): ?string
    {
        if (!$this->directorAccess->isConnected($corporationId, [EveConstants::CORPORATION_ASSETS_SCOPE])) {
            return self::REASON_NO_DIRECTOR;
        }

        if (!$this->cachedAssetRepository->hasCorporationAssets($corporationId)) {
            return self::REASON_CORPORATION_ASSETS_NOT_SYNCED;
        }

        $visibility = $this->visibilityRepository->findByCorporationId($corporationId);
        if ($visibility === null || $visibility->divisionsVisibleTo($owner) === []) {
            return self::REASON_NO_VISIBLE_DIVISION;
        }

        return null;
    }

    /**
     * @param list<CachedAsset> $contents
     *
     * @return array<int, int> typeId => total quantity
     */
    private function quantitiesOf(array $contents): array
    {
        $quantities = [];
        foreach ($contents as $content) {
            $typeId = $content->getTypeId();
            $quantities[$typeId] = isset($quantities[$typeId]) ? $quantities[$typeId] + $content->getQuantity() : $content->getQuantity();
        }

        return $quantities;
    }

    /**
     * Find the containers carrying one of the declared names (case and edge spaces ignored) and collect
     * everything stored inside them, sub-containers included. Each asset counts once.
     *
     * @param CachedAsset[] $visibleAssets
     * @param list<string> $containerNames
     *
     * @return array{rootItemIds: list<int>, contents: list<CachedAsset>, missingContainerNames: list<string>}|null null when no asset has any of the names
     */
    private function walkNamedContainers(array $visibleAssets, array $containerNames): ?array
    {
        $wantedKeys = [];
        foreach ($containerNames as $containerName) {
            $wantedKeys[IndustryProjectContainer::keyOf($containerName)] = false;
        }

        $rootItemIds = [];
        foreach ($visibleAssets as $asset) {
            $itemName = $asset->getItemName();
            if ($itemName === null) {
                continue;
            }

            $key = IndustryProjectContainer::keyOf($itemName);
            if (isset($wantedKeys[$key])) {
                $wantedKeys[$key] = true;
                $rootItemIds[] = $asset->getItemId();
            }
        }

        if ($rootItemIds === []) {
            return null;
        }

        $contents = $this->contentsOfContainers($visibleAssets, $rootItemIds);

        $missingContainerNames = array_values(array_filter(
            $containerNames,
            static fn (string $containerName): bool => !$wantedKeys[IndustryProjectContainer::keyOf($containerName)],
        ));

        return ['rootItemIds' => $rootItemIds, 'contents' => $contents, 'missingContainerNames' => $missingContainerNames];
    }

    /**
     * @param IndustryProjectBomLine[] $materialItems
     * @return ProjectContainerVerificationResource[]
     */
    private function buildAllUnknown(array $materialItems, string $unknownReason, ?\DateTimeImmutable $assetsSyncedAt): array
    {
        return array_map(
            fn (IndustryProjectBomLine $item): ProjectContainerVerificationResource => $this->buildResource($item, null, null, self::STATUS_UNKNOWN, $assetsSyncedAt, $unknownReason),
            $materialItems,
        );
    }

    /**
     * @param IndustryProjectBomLine[] $materialItems
     * @param list<string> $missingContainerNames
     * @return ProjectContainerVerificationResource[]
     */
    private function buildAllContainerNotFound(array $materialItems, string $status, ?\DateTimeImmutable $assetsSyncedAt, array $missingContainerNames): array
    {
        return array_map(
            fn (IndustryProjectBomLine $item): ProjectContainerVerificationResource => $this->buildResource($item, null, null, $status, $assetsSyncedAt, null, $missingContainerNames),
            $materialItems,
        );
    }

    /**
     * @param IndustryProjectBomLine[] $materialItems
     * @param array<int, int> $containerQuantities
     * @param list<string> $missingContainerNames
     * @param array<int, list<array{locationId: ?int, stationName: ?string, quantity: int}>> $stockStationsByType
     * @return ProjectContainerVerificationResource[]
     */
    private function buildVerificationResults(array $materialItems, array $containerQuantities, StartedJobConsumption $startedJobConsumption, ?\DateTimeImmutable $assetsSyncedAt, array $missingContainerNames, array $stockStationsByType): array
    {
        $results = [];

        foreach ($materialItems as $item) {
            $containerQty = isset($containerQuantities[$item->getTypeId()]) ? $containerQuantities[$item->getTypeId()] : 0;
            if ($startedJobConsumption->isUnknownFor($item->getTypeId())) {
                $results[] = $this->unknownBecauseOfJobs($item, $startedJobConsumption, $assetsSyncedAt);
                continue;
            }

            $consumedQty = $startedJobConsumption->consumedOf($item->getTypeId());
            $status = $this->determineStatus($containerQty, max(0, $item->getRequiredQuantity() - $consumedQty));
            $results[] = $this->buildResource($item, $containerQty, $consumedQty, $status, $assetsSyncedAt, null, $missingContainerNames, $stockStationsByType[$item->getTypeId()] ?? []);
        }

        return $results;
    }

    private function unknownBecauseOfJobs(IndustryProjectBomLine $item, StartedJobConsumption $startedJobConsumption, ?\DateTimeImmutable $assetsSyncedAt): ProjectContainerVerificationResource
    {
        $resource = $this->buildResource($item, null, null, self::STATUS_UNKNOWN, $assetsSyncedAt, self::REASON_JOB_CONSUMPTION_UNKNOWN);
        $resource->unknownLineNames = $startedJobConsumption->unknownLineNames();

        return $resource;
    }

    private function determineStatus(int $containerQuantity, int $requiredQuantity): string
    {
        if ($containerQuantity >= $requiredQuantity) {
            return self::STATUS_VERIFIED;
        }

        if ($containerQuantity > 0) {
            return self::STATUS_PARTIAL;
        }

        return self::STATUS_MISSING;
    }

    /**
     * @param list<string> $missingContainerNames
     * @param list<array{locationId: ?int, stationName: ?string, quantity: int}>|null $stockStations
     */
    private function buildResource(
        IndustryProjectBomLine $item,
        ?int $containerQuantity,
        ?int $consumedQuantity,
        string $status,
        ?\DateTimeImmutable $assetsSyncedAt,
        ?string $unknownReason = null,
        array $missingContainerNames = [],
        ?array $stockStations = null,
    ): ProjectContainerVerificationResource {
        $resource = new ProjectContainerVerificationResource();
        $resource->bomItemId = $item->getId()->toString();
        $resource->typeId = $item->getTypeId();
        $resource->typeName = $item->getTypeName();
        $resource->requiredQuantity = $item->getRequiredQuantity();
        $resource->containerQuantity = $containerQuantity;
        $resource->consumedQuantity = $consumedQuantity;
        $resource->status = $status;
        $resource->unknownReason = $unknownReason;
        $resource->assetsSyncedAt = $assetsSyncedAt;
        $resource->missingContainerNames = $missingContainerNames;
        $resource->stockStations = $stockStations;

        return $resource;
    }
}
