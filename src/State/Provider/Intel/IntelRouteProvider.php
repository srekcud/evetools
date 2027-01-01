<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelRoute;
use App\Dto\Intel\RoutePath;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Intel\IntelRoutePlanner;
use App\Service\Intel\RoutePreference;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<IntelRoute>
 */
final readonly class IntelRouteProvider implements ProviderInterface
{
    private const int MAXIMUM_AVOIDED_SYSTEMS = 50;

    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private IntelRoutePlanner $routePlanner,
        private MapSolarSystemRepository $solarSystemRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelRoute
    {
        $user = $this->authenticatedUser->require();
        $query = IntelQueryParameters::of($context);
        $from = IntelQueryParameters::requiredPositiveInt($query, 'fromSolarSystemId');
        $to = IntelQueryParameters::requiredPositiveInt($query, 'toSolarSystemId');
        $useBridges = IntelQueryParameters::flag($query, 'useBridges', true);
        $avoid = IntelQueryParameters::positiveIntList($query, 'avoid', self::MAXIMUM_AVOIDED_SYSTEMS);

        $preference = IntelQueryParameters::choice($query, 'preference', RoutePreference::class, RoutePreference::Shortest);

        $plan = $this->routePlanner->plan($user, $from, $to, $useBridges, $avoid, $preference);

        $solarSystemIds = [$from, $to, ...($plan->shortest->systems ?? []), ...($plan->retained->systems ?? [])];
        $solarSystems = $this->solarSystemRepository->findWithRegionBySolarSystemIds(array_values(array_unique($solarSystemIds)));
        if (!isset($solarSystems[$from], $solarSystems[$to])) {
            throw new NotFoundHttpException('Unknown origin or destination solar system');
        }
        $namesById = array_map(static fn (array $solarSystem): string => $solarSystem['solarSystemName'], $solarSystems);

        $route = new IntelRoute();
        $route->shortest = null === $plan->shortest ? null : $this->describe($plan->shortest, $namesById);
        $route->retained = null === $plan->retained ? null : $this->describe($plan->retained, $namesById);

        return $route;
    }

    /**
     * @param array<int, string> $namesById
     *
     * @return array{jumps: int, viaAnsiblexGate: bool, systems: list<array{solarSystemId: int, solarSystemName: string, viaAnsiblexFromPrevious: bool}>}
     */
    private function describe(RoutePath $path, array $namesById): array
    {
        return [
            'jumps' => $path->jumps,
            'viaAnsiblexGate' => $path->viaAnsiblexGate,
            'systems' => array_map(
                static fn (int $solarSystemId): array => [
                    'solarSystemId' => $solarSystemId,
                    'solarSystemName' => $namesById[$solarSystemId] ?? throw new \UnexpectedValueException(\sprintf('Solar system %d is missing from the SDE', $solarSystemId)),
                    'viaAnsiblexFromPrevious' => \in_array($solarSystemId, $path->viaAnsiblexFromPreviousIds, true),
                ],
                $path->systems,
            ),
        ];
    }
}
