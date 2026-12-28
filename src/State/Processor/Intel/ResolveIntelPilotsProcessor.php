<?php

declare(strict_types=1);

namespace App\State\Processor\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Input\Intel\ResolveIntelPilotsInput;
use App\ApiResource\Intel\IntelPilotResolution;
use App\Exception\EsiApiException;
use App\Service\Account\AuthenticatedUser;
use App\Service\Intel\IntelPilotResolver;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * @implements ProcessorInterface<ResolveIntelPilotsInput, IntelPilotResolution>
 */
final readonly class ResolveIntelPilotsProcessor implements ProcessorInterface
{
    private const int BAD_GATEWAY = 502;

    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IntelPilotResolver $pilotResolver,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): IntelPilotResolution
    {
        $this->authenticatedUser->require();

        $resolution = new IntelPilotResolution();
        try {
            $resolution->pilots = $this->pilotResolver->resolve(array_map(trim(...), $data->names ?? throw new \LogicException('The names are validated before the processor runs')));
        } catch (EsiApiException|\UnexpectedValueException $exception) {
            throw new HttpException(self::BAD_GATEWAY, 'The EVE API could not resolve the pilot names', $exception);
        }

        return $resolution;
    }
}
