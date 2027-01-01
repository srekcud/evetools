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
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<mixed, void>
 */
final readonly class DeleteFleetDoctrineFitProcessor implements ProcessorInterface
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
        $doctrine = $this->doctrineRepository->findOwned(UuidOrNotFound::of($uriVariables['doctrineId'], 'Doctrine not found'), $user);
        if (null === $doctrine) {
            throw new NotFoundHttpException('Doctrine not found');
        }

        $fitId = UuidOrNotFound::of($uriVariables['id'], 'Fit not found');
        foreach ($doctrine->getFits() as $fit) {
            if (!$fit->getId()->equals($fitId)) {
                continue;
            }
            if (1 === $doctrine->getFits()->count()) {
                throw new UnprocessableEntityHttpException('The last fit of a doctrine cannot be deleted, delete the doctrine instead');
            }
            $doctrine->removeFit($fit);
            $this->entityManager->flush();

            return;
        }

        throw new NotFoundHttpException('Fit not found');
    }
}
