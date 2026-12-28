<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelMap;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Intel\IntelLinks;
use App\Service\Intel\ShortestJumps;
use App\Service\Intel\UserJumpDistances;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProviderInterface<IntelMap>
 */
final readonly class IntelMapProvider implements ProviderInterface
{
    private const array ALLOWED_RANGES = [2, 3, 5, 8];

    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private UserJumpDistances $jumpDistances,
        private MapSolarSystemRepository $solarSystemRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelMap
    {
        $user = $this->authenticatedUser->require();
        $query = IntelQueryParameters::of($context);
        $originSolarSystemId = IntelQueryParameters::requiredPositiveInt($query, 'originSolarSystemId');
        $range = IntelQueryParameters::requiredPositiveInt($query, 'range');
        if (!\in_array($range, self::ALLOWED_RANGES, true)) {
            throw new UnprocessableEntityHttpException(\sprintf('The "range" parameter must be one of %s', implode(', ', self::ALLOWED_RANGES)));
        }

        $stargates = $this->jumpDistances->adjacencyListFor($user, false);
        $withBridges = $this->jumpDistances->adjacencyListFor($user, true);
        $jumpsBySolarSystemId = ShortestJumps::within($withBridges, $originSolarSystemId, $range);
        $solarSystems = $this->solarSystemRepository->findWithRegionBySolarSystemIds(array_keys($jumpsBySolarSystemId));
        if (!isset($solarSystems[$originSolarSystemId])) {
            throw new NotFoundHttpException('Unknown origin solar system');
        }

        $systems = [];
        foreach ($solarSystems as $solarSystemId => $solarSystem) {
            $systems[] = [...$solarSystem, 'jumps' => $jumpsBySolarSystemId[$solarSystemId]];
        }
        usort($systems, static fn (array $first, array $second): int => [$first['jumps'], $first['solarSystemId']] <=> [$second['jumps'], $second['solarSystemId']]);

        $map = new IntelMap();
        $map->systems = $systems;
        $map->links = array_map(
            static fn (array $link): array => ['fromSolarSystemId' => $link['from'], 'toSolarSystemId' => $link['to'], 'viaAnsiblex' => $link['viaAnsiblex']],
            IntelLinks::between(array_column($systems, 'solarSystemId'), $stargates, $withBridges),
        );

        return $map;
    }
}
