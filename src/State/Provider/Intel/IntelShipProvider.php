<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelShip;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Intel\IntelCurrentUser;

/**
 * @implements ProviderInterface<IntelShip>
 */
final readonly class IntelShipProvider implements ProviderInterface
{
    public function __construct(
        private IntelCurrentUser $currentUser,
        private InvTypeRepository $typeRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelShip
    {
        $this->currentUser->get();

        $resource = new IntelShip();
        $resource->ships = $this->typeRepository->findPublishedShipNames();

        return $resource;
    }
}
