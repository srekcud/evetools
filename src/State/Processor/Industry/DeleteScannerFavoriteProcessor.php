<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Repository\IndustryScannerFavoriteRepository;
use App\Service\Account\AuthenticatedUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<mixed, void>
 */
class DeleteScannerFavoriteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryScannerFavoriteRepository $favoriteRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        $typeId = (int) $uriVariables['typeId'];
        $entity = $this->favoriteRepository->findByUserAndTypeId($user, $typeId);

        if ($entity === null) {
            throw new NotFoundHttpException('Scanner favorite not found');
        }

        $this->entityManager->remove($entity);
        $this->entityManager->flush();
    }
}
