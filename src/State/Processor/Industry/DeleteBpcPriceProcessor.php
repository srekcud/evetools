<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Repository\IndustryBpcPriceRepository;
use App\Service\Account\AuthenticatedUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<mixed, void>
 */
class DeleteBpcPriceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryBpcPriceRepository $bpcPriceRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        $blueprintTypeId = (int) $uriVariables['blueprintTypeId'];
        $entity = $this->bpcPriceRepository->findByUserAndBlueprint($user, $blueprintTypeId);

        if ($entity === null) {
            throw new NotFoundHttpException('BPC price not found');
        }

        $this->entityManager->remove($entity);
        $this->entityManager->flush();
    }
}
