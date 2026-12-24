<?php

declare(strict_types=1);

namespace App\State\Provider\Me;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Me\NetWorthResource;
use App\Entity\User;
use App\Service\NetWorth\NetWorthCalculator;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * @implements ProviderInterface<NetWorthResource>
 */
class NetWorthProvider implements ProviderInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly NetWorthCalculator $calculator,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): NetWorthResource
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }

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
