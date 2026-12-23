<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Constant\EveConstants;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryStructureConfig;
use App\Entity\User;
use App\Enum\SourcingMarket;
use App\Repository\CachedStructureRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\Sde\StaStationRepository;
use App\Service\Memory\ReadScopeMemory;

final readonly class ActionPlaceResolver
{
    private const string OWNER_CONFIGURATIONS = 'action-place-owner-configurations';
    private const string JITA_PLACE = 'action-place-jita';
    private const string SOLAR_SYSTEM_NAMES = 'action-place-solar-system-names';

    public function __construct(
        private StaStationRepository $stationRepository,
        private CachedStructureRepository $cachedStructureRepository,
        private IndustryStructureConfigRepository $structureConfigRepository,
        private MapSolarSystemRepository $solarSystemRepository,
        private ReadScopeMemory $memory,
    ) {
    }

    public function ofMarket(?SourcingMarket $market, User $viewer): ActionPlace
    {
        return match ($market) {
            null => ActionPlace::unknown(ActionPlace::UNKNOWN_MARKET_NOT_CHOSEN),
            SourcingMarket::Jita => $this->jita(),
            SourcingMarket::Structure => $this->marketStructureOf($viewer),
        };
    }

    public function ofStep(IndustryProjectBomLine $line, User $owner): ActionPlace
    {
        $plannedStructureId = $line->getPlannedStructureId();
        if (null === $plannedStructureId) {
            return ActionPlace::unknown(ActionPlace::UNKNOWN_STATION_UNRESOLVED);
        }

        $configuration = $this->configurationsOf($owner)[$plannedStructureId] ?? null;
        $locationId = $configuration?->getLocationId();
        if (null === $configuration || null === $locationId) {
            return ActionPlace::unknown(ActionPlace::UNKNOWN_STATION_UNRESOLVED);
        }
        $solarSystemId = $configuration->getSolarSystemId();

        return ActionPlace::station($locationId, $configuration->getName(), $solarSystemId, $this->solarSystemNameOf($solarSystemId));
    }

    /**
     * @return array<string, IndustryStructureConfig>
     */
    private function configurationsOf(User $owner): array
    {
        return $this->memory->remember(self::OWNER_CONFIGURATIONS, spl_object_id($owner), function () use ($owner): array {
            $configurations = [];
            foreach ($this->structureConfigRepository->findByUser($owner) as $configuration) {
                $configurations[$configuration->getId()->toRfc4122()] ??= $configuration;
            }

            return $configurations;
        });
    }

    private function jita(): ActionPlace
    {
        return $this->memory->remember(self::JITA_PLACE, EveConstants::JITA_STATION_ID, function (): ActionPlace {
            $station = $this->stationRepository->findByStationId(EveConstants::JITA_STATION_ID);

            return ActionPlace::station(
                EveConstants::JITA_STATION_ID,
                $station?->getStationName(),
                EveConstants::JITA_SOLAR_SYSTEM_ID,
                $station?->getSolarSystem()->getSolarSystemName() ?? $this->solarSystemNameOf(EveConstants::JITA_SOLAR_SYSTEM_ID),
            );
        });
    }

    private function marketStructureOf(User $viewer): ActionPlace
    {
        $structureId = $viewer->getEffectiveMarketStructureId();
        if (null === $structureId) {
            return ActionPlace::unknown(ActionPlace::UNKNOWN_MARKET_STRUCTURE_UNSET);
        }

        $solarSystemId = $this->cachedStructureRepository->findByStructureId($structureId)?->getSolarSystemId();

        return ActionPlace::station($structureId, $viewer->getEffectiveMarketStructureName(), $solarSystemId, $this->solarSystemNameOf($solarSystemId));
    }

    private function solarSystemNameOf(?int $solarSystemId): ?string
    {
        if (null === $solarSystemId) {
            return null;
        }

        return $this->memory->remember(
            self::SOLAR_SYSTEM_NAMES,
            $solarSystemId,
            fn (): ?string => $this->solarSystemRepository->findBySolarSystemId($solarSystemId)?->getSolarSystemName(),
        );
    }
}
