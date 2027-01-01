<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Doctrine;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Doctrine\FleetDoctrineResource;
use App\Repository\FleetDoctrineRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Doctrine\FleetDoctrinePilots;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\FleetDoctrineResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<FleetDoctrineResource>
 */
final readonly class FleetDoctrineItemProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private FleetDoctrineRepository $doctrineRepository,
        private FleetDoctrinePilots $pilots,
        private FleetDoctrineResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): FleetDoctrineResource
    {
        $user = $this->authenticatedUser->require();
        $doctrine = $this->doctrineRepository->findOwned(UuidOrNotFound::of($uriVariables['id'], 'Doctrine not found'), $user);
        if (null === $doctrine) {
            throw new NotFoundHttpException('Doctrine not found');
        }

        if ($operation instanceof Delete) {
            return $this->mapper->identityOf($doctrine);
        }

        return $this->mapper->resourceOf($doctrine, $this->pilots->reportsOf($doctrine));
    }
}
