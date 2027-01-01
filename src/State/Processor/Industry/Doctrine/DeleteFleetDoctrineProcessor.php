<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Doctrine;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Repository\FleetDoctrineRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\UuidOrNotFound;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<mixed, void>
 */
final readonly class DeleteFleetDoctrineProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private FleetDoctrineRepository $doctrineRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();
        $doctrine = $this->doctrineRepository->findOwned(UuidOrNotFound::of($uriVariables['id'], 'Doctrine not found'), $user);
        if (null === $doctrine) {
            throw new NotFoundHttpException('Doctrine not found');
        }

        $this->entityManager->remove($doctrine);
        $this->entityManager->flush();
    }
}
