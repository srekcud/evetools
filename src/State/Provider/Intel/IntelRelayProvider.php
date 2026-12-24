<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelRelay as IntelRelayResource;
use App\Service\Intel\IntelCurrentUser;
use App\Service\Intel\IntelRelay;
use App\Service\Intel\IntelRelayBuffer;

/**
 * @implements ProviderInterface<IntelRelayResource>
 */
final readonly class IntelRelayProvider implements ProviderInterface
{
    public function __construct(
        private IntelCurrentUser $currentUser,
        private IntelRelay $intelRelay,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelRelayResource
    {
        $resource = new IntelRelayResource();
        $resource->reports = $this->intelRelay->recent($this->currentUser->get());
        $resource->lifetimeSeconds = IntelRelayBuffer::LIFETIME_SECONDS;

        return $resource;
    }
}
