<?php

declare(strict_types=1);

namespace App\Service\Assets;

use App\Entity\CachedAsset;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\CorpAssetVisibilityRepository;
use App\Service\Memory\ReadScopeMemory;

class VisibleCorporationAssetsFinder
{
    private const string VISIBLE_ASSETS = 'visible-corporation-assets';

    public function __construct(
        private readonly CachedAssetRepository $cachedAssetRepository,
        private readonly CorpAssetVisibilityRepository $visibilityRepository,
        private readonly ReadScopeMemory $memory,
    ) {
    }

    /**
     * @return CachedAsset[]
     */
    public function findVisibleAssets(int $corporationId, ?string $divisionName = null, ?User $viewer = null): array
    {
        $key = implode('|', [$corporationId, $divisionName ?? '', null === $viewer ? 'no-viewer' : spl_object_id($viewer)]);

        return $this->memory->remember(self::VISIBLE_ASSETS, $key, fn (): array => $this->readVisibleAssets($corporationId, $divisionName, $viewer));
    }

    /**
     * @return CachedAsset[]
     */
    private function readVisibleAssets(int $corporationId, ?string $divisionName, ?User $viewer): array
    {
        $visibility = $this->visibilityRepository->findByCorporationId($corporationId);
        if ($visibility === null) {
            return [];
        }

        $allowedDivisions = $visibility->divisionsVisibleTo($viewer);
        if ($allowedDivisions === []) {
            return [];
        }

        $hangarAssets = $divisionName === null
            ? $this->cachedAssetRepository->findByCorporationAndDivisions($corporationId, $allowedDivisions)
            : $this->cachedAssetRepository->findByCorporationDivisionNameAndFlags($corporationId, $divisionName, $allowedDivisions);

        $containerContents = $this->cachedAssetRepository->findContentsOfContainers(
            $corporationId,
            array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $hangarAssets),
        );

        return [...$hangarAssets, ...$containerContents];
    }

    /**
     * @param list<string> $containerNames
     * @return list<CachedAsset>
     */
    public function findVisibleNamedContainers(int $corporationId, array $containerNames, User $viewer): array
    {
        return [];
    }

    /**
     * @param list<string> $containerNames
     * @param list<int> $divisionNumbers
     * @return list<CachedAsset>
     */
    public function findNamedContainersInDivisions(int $corporationId, array $containerNames, array $divisionNumbers): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function visibleDivisionNames(int $corporationId, ?User $viewer): array
    {
        $visibility = $this->visibilityRepository->findByCorporationId($corporationId);
        if ($visibility === null) {
            return [];
        }

        $divisionNamesByNumber = $this->cachedAssetRepository->findDistinctDivisions($corporationId);

        return array_values(array_unique(array_filter(array_map(
            static fn (int $division): ?string => $divisionNamesByNumber[$division] ?? null,
            $visibility->divisionsVisibleTo($viewer),
        ))));
    }
}
