<?php

declare(strict_types=1);

namespace App\State\Processor\Me;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Me\StartupRefreshResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Sync\StartupRefresh;
use App\Service\Sync\StartupRefreshSync;

/**
 * @implements ProcessorInterface<mixed, StartupRefreshResource>
 */
final readonly class StartupRefreshProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private StartupRefresh $startupRefresh,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): StartupRefreshResource
    {
        $user = $this->authenticatedUser->require();

        $outcome = $this->startupRefresh->run($user);

        $resource = new StartupRefreshResource();
        $resource->applies = $outcome->applies;
        $resource->syncs = array_map(
            static fn (StartupRefreshSync $sync): array => [
                'syncType' => $sync->syncType,
                'status' => $sync->status->value,
                'expected' => $sync->expected,
                'lastReadAt' => $sync->lastReadAt?->format(\DateTimeInterface::ATOM),
            ],
            $outcome->syncs,
        );

        return $resource;
    }
}
