<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Repository\IndustryStockpileImportRepository;
use App\Repository\IndustryStockpileTargetRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\UuidOrNotFound;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<mixed, void>
 */
class DeleteStockpileTargetProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryStockpileTargetRepository $targetRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly IndustryStockpileImportRepository $importRepository,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        $target = $this->targetRepository->find(UuidOrNotFound::of($uriVariables['id'], 'Stockpile target not found'));

        if ($target === null || $target->getUser() !== $user) {
            throw new NotFoundHttpException('Stockpile target not found');
        }

        $this->entityManager->remove($target);
        $this->entityManager->flush();

        $sourceProductTypeId = $target->getSourceProductTypeId();
        if ($sourceProductTypeId !== null && $this->targetRepository->count(['user' => $user, 'sourceProductTypeId' => $sourceProductTypeId]) === 0) {
            $this->importRepository->deleteAllForUserAndProduct($user, $sourceProductTypeId);
        }
    }
}
