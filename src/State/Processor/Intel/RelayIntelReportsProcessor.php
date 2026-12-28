<?php

declare(strict_types=1);

namespace App\State\Processor\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Input\Intel\RelayedIntelReportInput;
use App\ApiResource\Input\Intel\RelayIntelReportsInput;
use App\ApiResource\Intel\IntelRelay as IntelRelayResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Intel\IntelRelay;

/**
 * @implements ProcessorInterface<RelayIntelReportsInput, IntelRelayResource>
 */
final readonly class RelayIntelReportsProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IntelRelay $intelRelay,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): IntelRelayResource
    {
        $user = $this->authenticatedUser->require();

        $resource = new IntelRelayResource();
        $resource->reports = $this->intelRelay->publish($user, array_map(
            static fn (mixed $report): array => $report instanceof RelayedIntelReportInput
                ? $report->toValidatedReport()
                : throw new \LogicException('The reports are validated before the processor runs'),
            $data->reports,
        ));

        return $resource;
    }
}
