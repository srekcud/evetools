<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Doctrine;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Doctrine\FleetDoctrineLossesResource;
use App\ApiResource\Input\Industry\Doctrine\RestockFleetDoctrineLossesInput;
use App\Dto\CharacterLossReading;
use App\Enum\LossReadingStatus;
use App\Industry\Domain\FleetDoctrine\HullLoss;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Doctrine\FleetDoctrineLossesReader;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @implements ProviderInterface<FleetDoctrineLossesResource>
 */
final readonly class FleetDoctrineLossesProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private FleetDoctrineLossesReader $lossesReader,
        private RequestStack $requestStack,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): FleetDoctrineLossesResource
    {
        $user = $this->authenticatedUser->require();
        $report = $this->lossesReader->read($user, $this->requestedDays());

        $resource = new FleetDoctrineLossesResource();
        $resource->days = $report->days;
        $resource->hulls = array_map(
            static fn (HullLoss $hull): array => [
                'hullTypeId' => $hull->hullTypeId,
                'hullName' => $report->hullNames[$hull->hullTypeId] ?? null,
                'losses' => $hull->losses,
                'doctrineNames' => $hull->doctrineNames,
                'inDoctrine' => $hull->isInDoctrine(),
            ],
            $report->losses->hulls,
        );
        $resource->characters = array_map(
            static fn (CharacterLossReading $reading): array => [
                'characterId' => $reading->eveCharacterId,
                'characterName' => $reading->characterName,
                'status' => $reading->status->value,
                'lossCount' => \in_array($reading->status, [LossReadingStatus::Read, LossReadingStatus::Partial], true) ? \count($reading->lostShipTypeIds) : null,
            ],
            $report->readings,
        );

        return $resource;
    }

    private function requestedDays(): int
    {
        $requested = $this->requestStack->getCurrentRequest()?->query->get('days');
        if (null === $requested) {
            return RestockFleetDoctrineLossesInput::DEFAULT_DAYS;
        }

        $days = filter_var($requested, \FILTER_VALIDATE_INT);
        if (false === $days || $days < RestockFleetDoctrineLossesInput::MINIMUM_DAYS || $days > RestockFleetDoctrineLossesInput::MAXIMUM_DAYS) {
            throw new BadRequestHttpException(\sprintf('days must be an integer between %d and %d', RestockFleetDoctrineLossesInput::MINIMUM_DAYS, RestockFleetDoctrineLossesInput::MAXIMUM_DAYS));
        }

        return $days;
    }
}
