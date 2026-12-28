<?php

declare(strict_types=1);

namespace App\State\Processor\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Message\TriggerPlanetarySync;
use App\Service\Account\AuthenticatedUser;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * @implements ProcessorInterface<object, void>
 */
class SyncPlanetaryProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly MessageBusInterface $messageBus,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        $this->messageBus->dispatch(new TriggerPlanetarySync());
    }
}
