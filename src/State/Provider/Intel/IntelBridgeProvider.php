<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelBridge;
use App\Entity\AnsiblexJumpGate;
use App\Repository\AnsiblexJumpGateRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Intel\IntelBridgeStaleness;
use App\Service\Intel\ShortestJumps;
use App\Service\Intel\UserJumpDistances;
use Symfony\Component\Clock\ClockInterface;

/**
 * @implements ProviderInterface<IntelBridge>
 */
final readonly class IntelBridgeProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private AnsiblexJumpGateRepository $gateRepository,
        private MapSolarSystemRepository $solarSystemRepository,
        private UserJumpDistances $jumpDistances,
        private ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelBridge
    {
        $user = $this->authenticatedUser->require();
        $originSolarSystemId = IntelQueryParameters::optionalPositiveInt(IntelQueryParameters::of($context), 'originSolarSystemId');

        $resource = new IntelBridge();
        $allianceId = $user->getMainCharacter()?->getAllianceId();
        if (null === $allianceId) {
            return $resource;
        }

        $resource->allianceId = $allianceId;
        $gates = $this->gateRepository->findAllByAlliance($allianceId);
        $jumpsFromOrigin = null === $originSolarSystemId ? [] : ShortestJumps::from($this->jumpDistances->adjacencyListFor($user, true), $originSolarSystemId);
        $regionNames = $this->regionNamesOfSystems($gates);
        $now = $this->clock->now();

        $resource->bridges = array_values(array_map(
            fn (AnsiblexJumpGate $gate): array => [
                'structureId' => $gate->getStructureId(),
                'name' => $gate->getName(),
                'source' => [
                    'solarSystemId' => $gate->getSourceSolarSystemId(),
                    'solarSystemName' => $gate->getSourceSolarSystemName(),
                    'regionName' => $regionNames[$gate->getSourceSolarSystemId()] ?? null,
                ],
                'destination' => [
                    'solarSystemId' => $gate->getDestinationSolarSystemId(),
                    'solarSystemName' => $gate->getDestinationSolarSystemName(),
                    'regionName' => $regionNames[$gate->getDestinationSolarSystemId()] ?? null,
                ],
                'lastSeenAt' => $gate->getLastSeenAt()?->format(\DATE_ATOM),
                'stale' => IntelBridgeStaleness::isStale($gate->isActive(), $gate->getLastSeenAt(), $now),
                'jumpsFromOrigin' => $jumpsFromOrigin[$gate->getSourceSolarSystemId()] ?? null,
            ],
            $gates,
        ));

        return $resource;
    }

    /**
     * @param array<AnsiblexJumpGate> $gates
     *
     * @return array<int, string>
     */
    private function regionNamesOfSystems(array $gates): array
    {
        $solarSystemIds = [];
        foreach ($gates as $gate) {
            $solarSystemIds[$gate->getSourceSolarSystemId()] = true;
            $solarSystemIds[$gate->getDestinationSolarSystemId()] = true;
        }

        return array_map(
            static fn (array $solarSystem): string => $solarSystem['regionName'],
            $this->solarSystemRepository->findWithRegionBySolarSystemIds(array_keys($solarSystemIds)),
        );
    }
}
