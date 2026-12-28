<?php

declare(strict_types=1);

namespace App\State\Provider\Assets;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Assets\AssetBrowseResource;
use App\ApiResource\Assets\CharacterAssetLocationsResource;
use App\ApiResource\Assets\CorporationAssetLocationsResource;
use App\Repository\AssetBrowseRepository;
use App\Service\Sync\CorporationAssetsRefreshGate;

/**
 * @implements ProviderInterface<AssetBrowseResource>
 */
final readonly class AssetLocationsProvider implements ProviderInterface
{
    public function __construct(
        private AssetBrowseOwnerResolver $ownerResolver,
        private AssetBrowseRepository $repository,
        private CorporationAssetsRefreshGate $refreshGate,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CharacterAssetLocationsResource|CorporationAssetLocationsResource
    {
        $owner = $this->ownerResolver->resolve($uriVariables);
        $summary = $this->repository->summarize($owner->scope);

        if ($owner->corporationId === null) {
            $resource = new CharacterAssetLocationsResource();
            $resource->characterId = $owner->scope->characterId ?? throw new \LogicException('A character scope carries its id');
        } else {
            $resource = new CorporationAssetLocationsResource();
            $resource->nextRefreshAt = $this->refreshGate->nextRefreshAt($owner->corporationId)?->format('c');
        }

        $resource->itemCount = $summary['itemCount'];
        $resource->typeCount = $summary['typeCount'];
        $resource->systemCount = $summary['systemCount'];
        $resource->locationCount = $summary['locationCount'];
        $resource->lastSyncedAt = $summary['lastSyncedAt'];
        $resource->locations = $summary['locations'];

        return $resource;
    }
}
