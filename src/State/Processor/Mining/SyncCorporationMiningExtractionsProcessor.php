<?php

declare(strict_types=1);

namespace App\State\Processor\Mining;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Mining\CorporationMiningExtractionsResource;
use App\Message\SyncCorporationMiningExtractions;
use App\Service\Account\AuthenticatedUser;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * @implements ProcessorInterface<mixed, CorporationMiningExtractionsResource>
 */
final readonly class SyncCorporationMiningExtractionsProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private MessageBusInterface $messageBus,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CorporationMiningExtractionsResource
    {
        $user = $this->authenticatedUser->require();

        foreach ($user->getPlayerCorporationIds() as $corporationId) {
            $this->messageBus->dispatch(new SyncCorporationMiningExtractions($corporationId));
        }

        return new CorporationMiningExtractionsResource();
    }
}
