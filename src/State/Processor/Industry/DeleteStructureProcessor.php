<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Repository\IndustryStructureConfigRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\UuidOrNotFound;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<mixed, void>
 */
class DeleteStructureProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryStructureConfigRepository $structureConfigRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        $structure = $this->structureConfigRepository->find(UuidOrNotFound::of($uriVariables['id'], 'Structure not found'));

        if ($structure === null || $structure->getUser() !== $user) {
            throw new NotFoundHttpException('Structure not found');
        }

        // Corporation structure: hide for this user instead of deleting
        if ($structure->isCorporationStructure() && $structure->getLocationId() !== null) {
            $userId = $user->getId()?->toRfc4122();
            if ($userId !== null) {
                $structure->hideForUser($userId);
            }
            $structure->setIsDeleted(true);
            $this->entityManager->flush();

            return;
        }

        // Personal structure: hard delete
        $this->entityManager->remove($structure);
        $this->entityManager->flush();
    }
}
