<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Doctrine;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Doctrine\FleetDoctrineResource;
use App\ApiResource\Input\Industry\Doctrine\CreateFleetDoctrineInput;
use App\Entity\FleetDoctrine;
use App\Repository\FleetDoctrineRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Doctrine\FleetDoctrineFits;
use App\Service\Industry\Doctrine\FleetDoctrinePilots;
use App\State\Mapper\Industry\FleetDoctrineResourceMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<CreateFleetDoctrineInput, FleetDoctrineResource>
 */
final readonly class CreateFleetDoctrineProcessor implements ProcessorInterface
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

        \assert($data instanceof CreateFleetDoctrineInput);
        \assert(null !== $data->name && null !== $data->eft);

        if ($this->doctrineRepository->countByOwner($user) >= FleetDoctrine::MAXIMUM_PER_OWNER) {
            throw new UnprocessableEntityHttpException(\sprintf('At most %d doctrines can be saved', FleetDoctrine::MAXIMUM_PER_OWNER));
        }

        $fits = $this->fits->fromEft($data->eft);
        if (\count($fits) > FleetDoctrine::MAXIMUM_FITS) {
            throw new UnprocessableEntityHttpException(\sprintf('A doctrine holds at most %d fits', FleetDoctrine::MAXIMUM_FITS));
        }

        $doctrine = (new FleetDoctrine())->setOwner($user)->setName(trim($data->name));
        foreach ($fits as $fit) {
            $doctrine->addFit($fit);
        }

        $this->entityManager->persist($doctrine);
        $this->entityManager->flush();

        return $this->mapper->resourceOf($doctrine, $this->pilots->reportsOf($doctrine));
    }
}
