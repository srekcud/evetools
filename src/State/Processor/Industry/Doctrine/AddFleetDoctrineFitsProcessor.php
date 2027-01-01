<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Doctrine;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Doctrine\FleetDoctrineResource;
use App\ApiResource\Input\Industry\Doctrine\AddFleetDoctrineFitsInput;
use App\Entity\FleetDoctrine;
use App\Repository\FleetDoctrineRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Doctrine\FleetDoctrineFits;
use App\Service\Industry\Doctrine\FleetDoctrinePilots;
use App\Service\UuidOrNotFound;
use App\State\Mapper\Industry\FleetDoctrineResourceMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<AddFleetDoctrineFitsInput, FleetDoctrineResource>
 */
final readonly class AddFleetDoctrineFitsProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private FleetDoctrineRepository $doctrineRepository,
        private FleetDoctrineFits $fits,
        private FleetDoctrinePilots $pilots,
        private FleetDoctrineResourceMapper $mapper,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): FleetDoctrineResource
    {
        $user = $this->authenticatedUser->require();

        \assert($data instanceof AddFleetDoctrineFitsInput);
        \assert(null !== $data->eft);

        $doctrine = $this->doctrineRepository->findOwned(UuidOrNotFound::of($uriVariables['id'], 'Doctrine not found'), $user);
        if (null === $doctrine) {
            throw new NotFoundHttpException('Doctrine not found');
        }

        $fits = $this->fits->fromEft($data->eft);
        if ($doctrine->getFits()->count() + \count($fits) > FleetDoctrine::MAXIMUM_FITS) {
            throw new UnprocessableEntityHttpException(\sprintf('A doctrine holds at most %d fits', FleetDoctrine::MAXIMUM_FITS));
        }

        foreach ($fits as $fit) {
            $doctrine->addFit($fit);
        }
        $this->entityManager->flush();

        return $this->mapper->resourceOf($doctrine, $this->pilots->reportsOf($doctrine));
    }
}
