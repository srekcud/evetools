<?php

declare(strict_types=1);

namespace App\State\Provider\Escalation;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Escalation\EscalationResource;
use App\Repository\EscalationRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Mapper\Escalation\EscalationResourceMapper;

/**
 * @implements ProviderInterface<EscalationResource>
 */
class EscalationCorpProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly EscalationRepository $escalationRepository,
    ) {
    }

    /**
     * @return EscalationResource[]
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $corporationId = $user->getCorporationId();
        if ($corporationId === null) {
            return [];
        }

        $entries = $this->escalationRepository->findByCorporation($corporationId, $user);

        // Also fetch alliance escalations from other corps
        $allianceId = $user->getAllianceId();
        if ($allianceId !== null) {
            $allianceEntries = $this->escalationRepository->findByAlliance($allianceId, $corporationId, $user);
            $entries = array_merge($entries, $allianceEntries);
            usort($entries, fn($a, $b) => $a->getExpiresAt() <=> $b->getExpiresAt());
        }

        return array_map(fn($e) => EscalationResourceMapper::toResource($e, false), $entries);
    }
}
