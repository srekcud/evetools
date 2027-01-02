<?php

declare(strict_types=1);

namespace App\Service\Assets;

use App\Entity\CachedAsset;
use App\Entity\IndustryProjectContainer;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\CorpAssetVisibilityRepository;
use App\Service\Memory\ReadScopeMemory;

class VisibleCorporationAssetsFinder
{
    private const string VISIBLE_ASSETS = 'visible-corporation-assets';
    private const string VISIBLE_NAMED_CONTAINERS = 'visible-corporation-named-containers';
    private const string VISIBLE_CONTAINERS_BY_ITEM_ID = 'visible-corporation-containers-by-item-id';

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
        $keys = self::nameKeysOf($containerNames);
        $key = implode('|', [$corporationId, implode(',', $keys), spl_object_id($viewer)]);

        return $this->memory->remember(self::VISIBLE_NAMED_CONTAINERS, $key, function () use ($corporationId, $containerNames, $viewer): array {
            $visibility = $this->visibilityRepository->findByCorporationId($corporationId);
            if ($visibility === null) {
                return [];
            }

            $allowedDivisions = $visibility->divisionsVisibleTo($viewer);
            if ($allowedDivisions === []) {
                return [];
            }

            return $this->findNamedContainersInDivisions($corporationId, $containerNames, $allowedDivisions);
        });
    }

    /**
     * @param list<string> $containerNames
     * @param list<int> $divisionNumbers
     * @return list<CachedAsset>
     */
    public function findNamedContainersInDivisions(int $corporationId, array $containerNames, array $divisionNumbers): array
    {
        $keys = self::nameKeysOf($containerNames);
        if ($keys === [] || $divisionNumbers === []) {
            return [];
        }

        $wantedKeys = array_flip($keys);
        $named = array_filter(
            $this->cachedAssetRepository->findCorporationAssetsNamed($corporationId, $keys),
            static fn (CachedAsset $asset): bool => null !== $asset->getItemName() && isset($wantedKeys[IndustryProjectContainer::keyOf($asset->getItemName())]),
        );

        return $this->withParentChainAndContents($corporationId, array_values($named), $divisionNumbers);
    }

    /**
     * @param list<int> $itemIds
     * @return list<CachedAsset>
     */
    public function findVisibleContainersByItemIds(int $corporationId, array $itemIds, User $viewer): array
    {
        sort($itemIds);
        $key = implode('|', [$corporationId, implode(',', $itemIds), spl_object_id($viewer)]);

        return $this->memory->remember(self::VISIBLE_CONTAINERS_BY_ITEM_ID, $key, function () use ($corporationId, $itemIds, $viewer): array {
            $allowedDivisions = $this->visibilityRepository->findByCorporationId($corporationId)?->divisionsVisibleTo($viewer) ?? [];
            if ($itemIds === [] || $allowedDivisions === []) {
                return [];
            }

            $asked = $this->cachedAssetRepository->findCorporationByItemIds($corporationId, $itemIds);

            return $this->withParentChainAndContents($corporationId, array_values($asked), $allowedDivisions);
        });
    }

    /**
     * @param list<CachedAsset> $starts
     * @param list<int> $divisionNumbers
     * @return list<CachedAsset>
     */
    private function withParentChainAndContents(int $corporationId, array $starts, array $divisionNumbers): array
    {
        $visible = $this->climbToVisibleHangar($corporationId, $starts, $divisionNumbers);
        $found = $visible['chainAssetsByItemId'];
        foreach ($visible['startsByDepth'] as $depth => $startsAtDepth) {
            $contents = $this->cachedAssetRepository->findContentsOfContainers(
                $corporationId,
                array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $startsAtDepth),
                CachedAssetRepository::MAX_CONTAINER_DEPTH - $depth,
            );
            foreach ($contents as $content) {
                $found[$content->getItemId()] = $content;
            }
        }

        return array_values($found);
    }

    /**
     * @param list<int> $itemIds
     * @return array<int, CachedAsset>
     */
    public function findVisibleByItemIds(int $corporationId, array $itemIds, User $viewer): array
    {
        $allowedDivisions = $this->visibilityRepository->findByCorporationId($corporationId)?->divisionsVisibleTo($viewer) ?? [];
        if ($itemIds === [] || $allowedDivisions === []) {
            return [];
        }

        $asked = $this->cachedAssetRepository->findCorporationByItemIds($corporationId, $itemIds);
        $visible = [];
        foreach ($this->climbToVisibleHangar($corporationId, array_values($asked), $allowedDivisions)['startsByDepth'] as $startsAtDepth) {
            foreach ($startsAtDepth as $asset) {
                $visible[$asset->getItemId()] = $asset;
            }
        }

        return $visible;
    }

    /**
     * @param list<CachedAsset> $starts
     * @param list<int> $divisionNumbers
     * @return array{startsByDepth: array<int, list<CachedAsset>>, chainAssetsByItemId: array<int, CachedAsset>}
     */
    private function climbToVisibleHangar(int $corporationId, array $starts, array $divisionNumbers): array
    {
        $flags = array_flip(array_map(static fn (int $division): string => "CorpSAG{$division}", $divisionNumbers));
        $chainAssetsByItemId = [];
        $startsByDepth = [];
        $climbers = array_map(static fn (CachedAsset $asset): array => ['start' => $asset, 'current' => $asset, 'depth' => 0, 'chain' => []], $starts);

        while ($climbers !== []) {
            $stillClimbing = [];
            foreach ($climbers as $climber) {
                $locationFlag = $climber['current']->getLocationFlag();
                if (null !== $locationFlag && isset($flags[$locationFlag])) {
                    $startsByDepth[$climber['depth']][] = $climber['start'];
                    foreach ([$climber['start'], ...$climber['chain'], $climber['current']] as $asset) {
                        $chainAssetsByItemId[$asset->getItemId()] = $asset;
                    }
                    continue;
                }
                if ('item' === $climber['current']->getLocationType() && $climber['depth'] < CachedAssetRepository::MAX_CONTAINER_DEPTH) {
                    $stillClimbing[] = $climber;
                }
            }

            if ($stillClimbing === []) {
                break;
            }

            $parentsById = $this->cachedAssetRepository->findCorporationByItemIds(
                $corporationId,
                array_values(array_unique(array_map(static fn (array $climber): int => $climber['current']->getLocationId(), $stillClimbing))),
            );
            $climbers = [];
            foreach ($stillClimbing as $climber) {
                $parent = $parentsById[$climber['current']->getLocationId()] ?? null;
                if (null === $parent) {
                    continue;
                }
                $climbers[] = [
                    'start' => $climber['start'],
                    'current' => $parent,
                    'depth' => $climber['depth'] + 1,
                    'chain' => [...$climber['chain'], $climber['current']],
                ];
            }
        }

        return ['startsByDepth' => $startsByDepth, 'chainAssetsByItemId' => $chainAssetsByItemId];
    }

    /**
     * @param list<string> $containerNames
     * @return list<string>
     */
    private static function nameKeysOf(array $containerNames): array
    {
        $keys = array_values(array_unique(array_map(IndustryProjectContainer::keyOf(...), $containerNames)));
        sort($keys);

        return $keys;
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
