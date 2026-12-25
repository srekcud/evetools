<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\CachedAsset;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectContainer;

final readonly class ProjectContainerReadingContext
{
    /**
     * @param list<IndustryProjectContainer> $containers
     * @param CachedAsset[] $visibleAssets
     * @param array<string, list<CachedAsset>> $assetsByNameKey
     */
    public function __construct(
        public IndustryProject $project,
        public array $containers,
        public array $visibleAssets,
        public array $assetsByNameKey,
        public AssetStations $stations,
        public ?\DateTimeImmutable $assetsSyncedAt,
    ) {
    }

    /**
     * @return list<CachedAsset>
     */
    public function namedAssetsOf(IndustryProjectContainer $container): array
    {
        return $this->assetsByNameKey[IndustryProjectContainer::keyOf($container->getName())] ?? [];
    }
}
