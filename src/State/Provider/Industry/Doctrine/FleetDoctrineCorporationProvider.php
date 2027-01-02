<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Doctrine;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Doctrine\FleetDoctrineCorporationResource;
use App\Repository\FleetDoctrineRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Doctrine\FleetDoctrineCorporationBoards;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\FleetDoctrineResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<FleetDoctrineCorporationResource>
 */
final readonly class FleetDoctrineCorporationProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private FleetDoctrineRepository $doctrineRepository,
        private FleetDoctrineCorporationBoards $boards,
        private FleetDoctrineResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): FleetDoctrineCorporationResource
    {
        $user = $this->authenticatedUser->require();
        $doctrine = $this->doctrineRepository->findOwned(UuidOrNotFound::of($uriVariables['id'], 'Doctrine not found'), $user);
        if (null === $doctrine) {
            throw new NotFoundHttpException('Doctrine not found');
        }

        return $this->mapper->corporationResourceOf($doctrine, $user->sharesSkillsWithCorporation(), $this->boards->of($doctrine, $user));
    }
}
