<?php

declare(strict_types=1);

namespace App\State\Mapper\StructureTimer;

use App\ApiResource\StructureTimer\StructureTimerResource;
use App\Entity\StructureTimer;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemRepository;

final readonly class StructureTimerResourceMapper
{
    public function __construct(
        private InvTypeRepository $typeRepository,
        private MapSolarSystemRepository $solarSystemRepository,
    ) {
    }

    /**
     * @param list<StructureTimer> $timers
     *
     * @return list<StructureTimerResource>
     */
    public function toResources(array $timers): array
    {
        $typeNames = $this->typeRepository->findNamesByTypeIds($this->distinctIds(array_map(static fn (StructureTimer $timer): ?int => $timer->getStructureTypeId(), $timers)));
        $systems = $this->solarSystemRepository->findWithRegionBySolarSystemIds($this->distinctIds(array_map(static fn (StructureTimer $timer): ?int => $timer->getSolarSystemId(), $timers)));

        return array_map(
            static function (StructureTimer $timer) use ($typeNames, $systems): StructureTimerResource {
                $typeId = $timer->getStructureTypeId();
                $systemId = $timer->getSolarSystemId();

                $resource = new StructureTimerResource();
                $resource->id = $timer->getId()?->toRfc4122() ?? '';
                $resource->corporationId = $timer->getCorporationId();
                $resource->structureId = $timer->getStructureId();
                $resource->structureTypeId = $typeId;
                $resource->structureTypeName = $typeId === null ? null : ($typeNames[$typeId] ?? null);
                $resource->solarSystemId = $systemId;
                $resource->solarSystemName = $systemId === null ? null : ($systems[$systemId]['solarSystemName'] ?? null);
                $resource->structureName = $timer->getStructureName();
                $resource->kind = $timer->getKind()->value;
                $resource->source = $timer->getSource()->value;
                $resource->exitAt = $timer->getExitAt()->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM);
                $resource->note = $timer->getNote();
                $resource->createdAt = $timer->getCreatedAt()->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM);

                return $resource;
            },
            $timers,
        );
    }

    public function toResource(StructureTimer $timer): StructureTimerResource
    {
        return $this->toResources([$timer])[0];
    }

    /**
     * @param list<?int> $ids
     *
     * @return list<int>
     */
    private function distinctIds(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, static fn (?int $id): bool => $id !== null)));
    }
}
