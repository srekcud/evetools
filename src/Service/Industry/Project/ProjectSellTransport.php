<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Industry\Application\SellTransportRoute;
use App\Industry\Application\WorkType;
use App\Entity\User;
use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\ProductionStructure;
use App\Repository\CachedStructureRepository;
use App\Service\Memory\ReadScopeMemory;

class ProjectSellTransport
{
    public function __construct(
        private readonly ProjectProductionPlanning $planning,
        private readonly CachedStructureRepository $cachedStructures,
        private readonly ReadScopeMemory $memory = new ReadScopeMemory(),
    ) {
    }

    public function routeOf(IndustryProject $project, ?SellStructure $sellStructure): SellTransportRoute
    {
        $owner = $project->getOwner();
        $ownerKey = $this->ownerKeyOf($owner);
        $favoriteSystems = $this->memory->remember('sell-transport.favorite-systems', $ownerKey, fn (): FavoriteSystems => $this->planning->favoriteSystemsOf($owner));
        $hub = $favoriteSystems->courierHub ?? throw new \LogicException('The favorite systems of a project owner always carry a courier hub.');

        return new SellTransportRoute(
            $hub,
            $this->productsSolarSystemIdOf($project, $ownerKey, $favoriteSystems->manufacturingSystemId),
            null === $sellStructure ? null : $this->memory->remember('sell-transport.structure-system', $sellStructure->id, fn (): ?int => $this->cachedStructures->findByStructureId($sellStructure->id)?->getSolarSystemId()),
        );
    }

    private function productsSolarSystemIdOf(IndustryProject $project, string $ownerKey, ?int $favoriteManufacturingSystemId): ?int
    {
        $choice = $project->getWorkStations()[WorkType::FinalProducts->value] ?? null;
        if (null === $choice) {
            return $favoriteManufacturingSystemId;
        }

        $structures = $this->memory->remember('sell-transport.structures', $ownerKey, fn (): array => $this->planning->structuresOf($project->getOwner()));
        foreach ($structures as $structure) {
            if ($structure->id === $choice['structureId']) {
                return $structure->solarSystemId;
            }
        }

        return null;
    }

    private function ownerKeyOf(User $owner): string
    {
        return $owner->getId()?->toRfc4122() ?? (string) spl_object_id($owner);
    }
}
