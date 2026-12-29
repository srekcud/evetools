<?php

declare(strict_types=1);

namespace App\State\Provider\Mining;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Mining\CorporationRoleAccessResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\CorporationRoleAccessInspector;

/**
 * @implements ProviderInterface<CorporationRoleAccessResource>
 */
final readonly class CorporationRoleAccessProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private CorporationRoleAccessInspector $inspector,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CorporationRoleAccessResource
    {
        $feature = CorporationRoleAccessResource::featureOf($context['request'] ?? null);
        $corporationId = (int) $uriVariables['corporationId'];

        $state = $this->inspector->inspect($this->authenticatedUser->require(), $corporationId, $feature);

        return CorporationRoleAccessResource::of($corporationId, $state->label(), $state->requiredRole, $state->characterRows());
    }
}
