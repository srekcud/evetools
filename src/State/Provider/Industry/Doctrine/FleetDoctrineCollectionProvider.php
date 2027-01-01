<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Doctrine;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Doctrine\FleetDoctrineSummaryResource;
use App\Entity\FleetDoctrine;
use App\Repository\FleetDoctrineRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Doctrine\FleetDoctrinePilots;
use App\State\Mapper\Industry\FleetDoctrineResourceMapper;

/**
 * @implements ProviderInterface<FleetDoctrineSummaryResource>
 */
final readonly class FleetDoctrineCollectionProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private FleetDoctrineRepository $doctrineRepository,
        private FleetDoctrinePilots $pilots,
        private FleetDoctrineResourceMapper $mapper,
    ) {
    }

    /**
     * @return list<FleetDoctrineSummaryResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        return array_map(
            fn (FleetDoctrine $doctrine): FleetDoctrineSummaryResource => $this->mapper->summaryOf($doctrine, $this->pilots->reportsOf($doctrine)),
            $this->doctrineRepository->findByOwner($user),
        );
    }
}
