<?php

declare(strict_types=1);

namespace App\State\Provider\Me;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Me\NetWorthResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\NetWorth\NetWorthCalculator;

/**
 * @implements ProviderInterface<NetWorthResource>
 */
class NetWorthProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly NetWorthCalculator $calculator,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): NetWorthResource
    {
        $user = $this->authenticatedUser->require();

        $breakdown = $this->calculator->calculate($user);

        $resource = new NetWorthResource();
        $resource->characterCount = $breakdown->characterCount;
        $resource->inventoryCharactersSynced = $breakdown->inventoryCharactersSynced;
        $resource->inventoryCharactersNeverSynced = $breakdown->inventoryCharactersNeverSynced;
        $resource->inventoryValue = $breakdown->inventoryValue;
        $resource->inventoryUnpricedTypeCount = $breakdown->inventoryUnpricedTypeCount;
        $resource->sellOrdersValue = $breakdown->sellOrdersValue;
        $resource->buyOrdersValue = $breakdown->buyOrdersValue;

        return $resource;
    }
}
