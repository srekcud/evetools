<?php

declare(strict_types=1);

namespace App\State\Provider\StructureTimer;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\StructureTimer\StructureTimerResource;
use App\Repository\StructureTimerRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Mapper\StructureTimer\StructureTimerResourceMapper;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * @implements ProviderInterface<StructureTimerResource>
 */
final readonly class StructureTimerDeleteProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private StructureTimerRepository $timerRepository,
        private StructureTimerResourceMapper $mapper,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StructureTimerResource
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

        return $this->mapper->toResource($timer);
    }
}
