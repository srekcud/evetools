<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Assets;

use App\Entity\CachedAsset;
use App\Entity\IndustryProjectContainer;

trait ReadsNamedCorporationAssets
{
    private static function namedAmong(array $assets, int $corporationId, array $nameKeys): array
    {
        return array_values(array_filter(
            $assets,
            static fn (CachedAsset $asset): bool => $asset->isCorporationAsset()
                && $corporationId === $asset->getCorporationId()
                && null !== $asset->getItemName()
                && \in_array(IndustryProjectContainer::keyOf($asset->getItemName()), $nameKeys, true),
        ));
    }

    private static function contentsWithin(array $assets, array $containerItemIds, int $maxDepth): array
    {
        $contents = [];
        $seenItemIds = [];
        for ($depth = 0; $depth < $maxDepth && [] !== $containerItemIds; ++$depth) {
            $level = array_values(array_filter(
                $assets,
                static fn (CachedAsset $asset): bool => \in_array($asset->getLocationId(), $containerItemIds, true) && !isset($seenItemIds[$asset->getItemId()]),
            ));
            foreach ($level as $asset) {
                $seenItemIds[$asset->getItemId()] = true;
            }
            $contents = [...$contents, ...$level];
            $containerItemIds = array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $level);
        }

        return $contents;
    }
}
