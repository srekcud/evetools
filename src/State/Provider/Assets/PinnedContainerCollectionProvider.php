<?php

declare(strict_types=1);

namespace App\State\Provider\Assets;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Assets\PinnedContainerResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Assets\PinnedContainerCatalog;
use App\State\Mapper\Assets\PinnedContainerResourceMapper;

/**
 * @implements ProviderInterface<PinnedContainerResource>
 */
class PinnedContainerCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly PinnedContainerCatalog $catalog,
    ) {
    }

    /**
     * @return list<PinnedContainerResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        return array_map(PinnedContainerResourceMapper::of(...), $this->catalog->entriesOf($user));
    }
}
