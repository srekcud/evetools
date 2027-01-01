<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Doctrine;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Doctrine\FleetDoctrineFitResource;
use App\Entity\FleetDoctrineFit;
use App\Repository\FleetDoctrineRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\FleetDoctrineResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<FleetDoctrineFitResource>
 */
final readonly class FleetDoctrineFitItemProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private FleetDoctrineRepository $doctrineRepository,
        private FleetDoctrineResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): FleetDoctrineFitResource
    {
        $user = $this->authenticatedUser->require();
        $doctrine = $this->doctrineRepository->findOwned(UuidOrNotFound::of($uriVariables['doctrineId'], 'Doctrine not found'), $user);
        if (null === $doctrine) {
            throw new NotFoundHttpException('Doctrine not found');
        }

        $fitId = UuidOrNotFound::of($uriVariables['id'], 'Fit not found');
        foreach ($doctrine->getFits() as $fit) {
            if ($fit->getId()->equals($fitId)) {
                return $this->mapper->fitIdentityOf($fit);
            }
        }

        throw new NotFoundHttpException('Fit not found');
    }
}
