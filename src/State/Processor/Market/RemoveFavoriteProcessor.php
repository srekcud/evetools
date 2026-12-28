<?php

declare(strict_types=1);

namespace App\State\Processor\Market;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Repository\MarketFavoriteRepository;
use App\Service\Account\AuthenticatedUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @implements ProcessorInterface<mixed, void> */
class RemoveFavoriteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly MarketFavoriteRepository $favoriteRepository,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        $typeId = (int) ($uriVariables['typeId'] ?? 0);
        $favorite = $this->favoriteRepository->findByUserAndType($user, $typeId);

        if ($favorite === null) {
            throw new NotFoundHttpException('Favorite not found');
        }

        $this->em->remove($favorite);
        $this->em->flush();
    }
}
