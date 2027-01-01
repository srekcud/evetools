<?php

declare(strict_types=1);

namespace App\State\Provider\StructureTimer;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\StructureTimer\StructureTimerResource;
use App\Repository\StructureTimerRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Mapper\StructureTimer\StructureTimerResourceMapper;

/**
 * @implements ProviderInterface<StructureTimerResource>
 */
final readonly class StructureTimerCollectionProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private StructureTimerRepository $timerRepository,
        private StructureTimerResourceMapper $mapper,
    ) {
    }

    /**
     * @return list<StructureTimerResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        return $this->mapper->toResources($this->timerRepository->findByCorporations($user->getPlayerCorporationIds()));
    }
}
