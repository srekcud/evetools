<?php

declare(strict_types=1);

namespace App\State\Processor\StructureTimer;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Repository\StructureTimerRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Mercure\MercurePublisherService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * @implements ProcessorInterface<mixed, void>
 */
final readonly class DeleteStructureTimerProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private StructureTimerRepository $timerRepository,
        private EntityManagerInterface $entityManager,
        private MercurePublisherService $mercurePublisher,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        $id = $uriVariables['id'] ?? null;
        if (!\is_string($id) || !Uuid::isValid($id)) {
            throw new NotFoundHttpException('Structure timer not found');
        }

        $timer = $this->timerRepository->find(Uuid::fromString($id));
        if ($timer === null || !\in_array($timer->getCorporationId(), $user->getPlayerCorporationIds(), true)) {
            throw new NotFoundHttpException('Structure timer not found');
        }

        $corporationId = $timer->getCorporationId();
        $this->entityManager->remove($timer);
        $this->entityManager->flush();
        $this->mercurePublisher->publishStructureTimersChanged($corporationId);
    }
}
