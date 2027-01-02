<?php

declare(strict_types=1);

namespace App\State\Mapper\Industry;

use App\ApiResource\Industry\Doctrine\CharacterFittingsResource;
use App\ApiResource\Industry\Doctrine\FleetDoctrineCorporationResource;
use App\ApiResource\Industry\Doctrine\FleetDoctrineFitResource;
use App\ApiResource\Industry\Doctrine\FleetDoctrineResource;
use App\ApiResource\Industry\Doctrine\FleetDoctrineSummaryResource;
use App\Entity\FleetDoctrine;
use App\Entity\FleetDoctrineFit;
use App\Service\Industry\Doctrine\CharacterFittingsReport;
use App\Service\Industry\Doctrine\CorporationBoard;
use App\Service\Industry\Doctrine\FitReport;

final readonly class FleetDoctrineResourceMapper
{
    /**
     * @param list<FitReport> $reports
     */
    public function summaryOf(FleetDoctrine $doctrine, array $reports): FleetDoctrineSummaryResource
    {
        $resource = new FleetDoctrineSummaryResource();
        $resource->id = $doctrine->getId()->toRfc4122();
        $resource->name = $doctrine->getName();
        $resource->createdAt = $doctrine->getCreatedAt()->format(\DateTimeInterface::ATOM);
        $resource->fits = array_map(
            static fn (FitReport $report): array => [
                'id' => $report->fit->getId()->toRfc4122(),
                'name' => $report->fit->getName(),
                'hullTypeId' => $report->fit->getHullTypeId(),
                'hullName' => $report->fit->getHullName(),
                'countByVerdict' => $report->countByVerdict,
            ],
            $reports,
        );

        return $resource;
    }

    /**
     * @param list<FitReport> $reports
     */
    public function resourceOf(FleetDoctrine $doctrine, array $reports): FleetDoctrineResource
    {
        $resource = $this->identityOf($doctrine);
        $resource->fits = array_map(
            static fn (FitReport $report): array => [
                'id' => $report->fit->getId()->toRfc4122(),
                'name' => $report->fit->getName(),
                'hullTypeId' => $report->fit->getHullTypeId(),
                'hullName' => $report->fit->getHullName(),
                'entries' => $report->fit->getEntries(),
                'unresolvedNames' => $report->fit->getUnresolvedNames(),
                'requirements' => $report->requirements,
                'pilots' => $report->pilots,
                'countByVerdict' => $report->countByVerdict,
            ],
            $reports,
        );

        return $resource;
    }

    /**
     * @param list<CorporationBoard> $boards
     */
    public function corporationResourceOf(FleetDoctrine $doctrine, bool $sharingEnabled, array $boards): FleetDoctrineCorporationResource
    {
        $resource = new FleetDoctrineCorporationResource();
        $resource->id = $doctrine->getId()->toRfc4122();
        $resource->sharingEnabled = $sharingEnabled;
        $resource->corporations = array_map(
            static fn (CorporationBoard $board): array => [
                'corporationId' => $board->corporationId,
                'corporationName' => $board->corporationName,
                'fits' => array_map(
                    static fn (FitReport $report): array => [
                        'id' => $report->fit->getId()->toRfc4122(),
                        'name' => $report->fit->getName(),
                        'hullTypeId' => $report->fit->getHullTypeId(),
                        'hullName' => $report->fit->getHullName(),
                        'pilots' => array_map(
                            static fn (array $pilot): array => [
                                'characterId' => $pilot['characterId'],
                                'characterName' => $pilot['characterName'],
                                'verdict' => $pilot['verdict'],
                                'missingSkills' => array_map(
                                    static fn (array $gap): array => [
                                        'skillId' => $gap['skillId'],
                                        'skillName' => $gap['skillName'],
                                        'requiredLevel' => $gap['requiredLevel'],
                                    ],
                                    array_values(array_filter($pilot['gaps'], static fn (array $gap): bool => null !== $gap['heldLevel'])),
                                ),
                            ],
                            $report->pilots,
                        ),
                        'countByVerdict' => $report->countByVerdict,
                    ],
                    $board->reports,
                ),
            ],
            $boards,
        );

        return $resource;
    }

    /**
     * @param list<CharacterFittingsReport> $reports
     */
    public function characterFittingsOf(array $reports): CharacterFittingsResource
    {
        $resource = new CharacterFittingsResource();
        $resource->characters = array_map(
            static fn (CharacterFittingsReport $report): array => [
                'characterId' => $report->characterId,
                'characterName' => $report->characterName,
                'status' => $report->status,
                'fittings' => $report->fittings,
            ],
            $reports,
        );

        return $resource;
    }

    public function identityOf(FleetDoctrine $doctrine): FleetDoctrineResource
    {
        $resource = new FleetDoctrineResource();
        $resource->id = $doctrine->getId()->toRfc4122();
        $resource->name = $doctrine->getName();
        $resource->createdAt = $doctrine->getCreatedAt()->format(\DateTimeInterface::ATOM);

        return $resource;
    }

    public function fitIdentityOf(FleetDoctrineFit $fit): FleetDoctrineFitResource
    {
        $resource = new FleetDoctrineFitResource();
        $resource->id = $fit->getId()->toRfc4122();
        $resource->name = $fit->getName();

        return $resource;
    }
}
