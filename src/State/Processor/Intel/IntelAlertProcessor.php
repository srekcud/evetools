<?php

declare(strict_types=1);

namespace App\State\Processor\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Input\Intel\IntelAlertInput;
use App\ApiResource\Intel\IntelAlert;
use App\Service\Account\AuthenticatedUser;
use App\Service\Intel\IntelAlertDispatcher;

/**
 * @implements ProcessorInterface<IntelAlertInput, IntelAlert>
 */
final readonly class IntelAlertProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IntelAlertDispatcher $alertDispatcher,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): IntelAlert
    {
        $user = $this->authenticatedUser->require();

        if (!$data instanceof IntelAlertInput
            || !\is_int($data->solarSystemId)
            || (null !== $data->hostileCount && !\is_int($data->hostileCount))
            || !\is_string($data->channel)
        ) {
            throw new \LogicException('The alert is validated before the processor runs');
        }

        $resource = new IntelAlert();
        $resource->sent = $this->alertDispatcher->alert($user, $data->solarSystemId, $data->hostileCount, $data->channel);

        return $resource;
    }
}
