<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

use App\Entity\User;
use App\Industry\Domain\FleetDoctrine\DoctrineLosses;
use App\Repository\FleetDoctrineRepository;
use App\Service\TypeNameResolver;
use Symfony\Component\Clock\ClockInterface;

final readonly class FleetDoctrineLossesReader
{
    public function __construct(
        private CharacterLossReader $lossReader,
        private FleetDoctrineRepository $doctrineRepository,
        private TypeNameResolver $typeNameResolver,
        private ClockInterface $clock,
    ) {
    }

    public function read(User $user, int $days): FleetDoctrineLossesReport
    {
        $since = $this->clock->now()->modify(\sprintf('-%d days', $days));

        $readings = [];
        $lostShipTypeIds = [];
        foreach ($user->getCharacters() as $character) {
            $reading = $this->lossReader->read($character, $since);
            $readings[] = $reading;
            array_push($lostShipTypeIds, ...$reading->lostShipTypeIds);
        }

        $doctrineNamesByHullTypeId = [];
        $hullNames = [];
        foreach ($this->doctrineRepository->findByOwner($user) as $doctrine) {
            foreach ($doctrine->getFits() as $fit) {
                $hullNames[$fit->getHullTypeId()] = $fit->getHullName();
                if (!\in_array($doctrine->getName(), $doctrineNamesByHullTypeId[$fit->getHullTypeId()] ?? [], true)) {
                    $doctrineNamesByHullTypeId[$fit->getHullTypeId()][] = $doctrine->getName();
                }
            }
        }

        $losses = DoctrineLosses::tally($lostShipTypeIds, $doctrineNamesByHullTypeId);
        $unnamedTypeIds = array_values(array_diff(array_map(static fn ($hull): int => $hull->hullTypeId, $losses->hulls), array_keys($hullNames)));
        if ([] !== $unnamedTypeIds) {
            $hullNames += $this->typeNameResolver->findNames($unnamedTypeIds);
        }

        return new FleetDoctrineLossesReport($days, $losses, $readings, $hullNames);
    }
}
