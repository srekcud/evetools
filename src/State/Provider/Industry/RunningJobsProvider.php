<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\RunningJobsResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\RunningJobsReader;

/**
 * @implements ProviderInterface<RunningJobsResource>
 */
class RunningJobsProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly RunningJobsReader $runningJobsReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): RunningJobsResource
    {
        $reading = $this->runningJobsReader->read($this->authenticatedUser->require());

        $resource = new RunningJobsResource();
        $resource->characters = $reading['characters'];
        $resource->timeline = $reading['timeline'];

        return $resource;
    }
}
