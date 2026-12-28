<?php

declare(strict_types=1);

namespace App\State\Provider\Mining;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Mining\MiningValuationProfileResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\MiningValuation\MiningValuationProfileReader;

/**
 * @implements ProviderInterface<MiningValuationProfileResource>
 */
final readonly class MiningValuationProfileProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private MiningValuationProfileReader $profileReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MiningValuationProfileResource
    {
        $user = $this->authenticatedUser->require();

        $settings = $this->profileReader->read($user);

        $resource = new MiningValuationProfileResource();
        $resource->market = $settings->market->value;
        $resource->side = $settings->side->value;
        $resource->form = $settings->form->value;
        $resource->structureId = $settings->structureId;
        $resource->structureName = $settings->structureName;
        $resource->exportTax = $settings->exportTax;
        $resource->persisted = $settings->persisted;

        return $resource;
    }
}
