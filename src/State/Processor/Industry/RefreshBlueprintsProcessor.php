<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Assets\SyncStatusResource;
use App\Message\SyncUserBlueprints;
use App\Service\Account\AuthenticatedUser;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * @implements ProcessorInterface<mixed, SyncStatusResource>
 */
final readonly class RefreshBlueprintsProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private MessageBusInterface $messageBus,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SyncStatusResource
    {
        $user = $this->authenticatedUser->require();

        $userId = $user->getId()?->toRfc4122() ?? throw new \LogicException('Cannot refresh the blueprints of a user without id');

        $this->messageBus->dispatch(new SyncUserBlueprints($userId));

        $result = new SyncStatusResource();
        $result->status = 'pending';
        $result->message = 'Blueprints sync started.';

        return $result;
    }
}
