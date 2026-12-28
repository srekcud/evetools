<?php

declare(strict_types=1);

namespace App\State\Processor\Assets;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Assets\PinnedContainerResource;
use App\Repository\PinnedContainerRepository;
use App\Service\Account\AuthenticatedUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * @implements ProcessorInterface<PinnedContainerResource, void>
 */
class UnpinContainerProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly EntityManagerInterface $entityManager,
        private readonly PinnedContainerRepository $pinRepository,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        \assert($data instanceof PinnedContainerResource);

        $pin = $data->itemId === null ? null : $this->pinRepository->findByUserAndItemId($user, $data->itemId);
        if ($pin === null) {
            throw new ConflictHttpException('This container is pinned by an active project');
        }

        $this->entityManager->remove($pin);
        $this->entityManager->flush();
    }
}
