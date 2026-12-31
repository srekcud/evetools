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
        $favoriteSystems = $this->favoriteSystemsOf($owner);
        $hub = $favoriteSystems->courierHub ?? throw new \LogicException('The favorite systems of a project owner always carry a courier hub.');

        return new SellTransportRoute(
            $hub,
            $this->productsSolarSystemIdOf($project, $favoriteSystems->manufacturingSystemId),
            null === $sellStructure ? null : $this->memory->remember('sell-transport.structure-system', $sellStructure->id, fn (): ?int => $this->cachedStructures->findByStructureId($sellStructure->id)?->getSolarSystemId()),
        );
    }

    private function productsSolarSystemIdOf(IndustryProject $project, ?int $favoriteManufacturingSystemId): ?int
    {
        $choice = $project->getWorkStations()[WorkType::FinalProducts->value] ?? null;
        if (null === $choice) {
            return $favoriteManufacturingSystemId;
        }

        foreach ($this->structuresOf($project->getOwner()) as $structure) {
            if ($structure->id === $choice['structureId']) {
                return $structure->solarSystemId;
            }
        }

        return null;
    }

    private function favoriteSystemsOf(User $owner): FavoriteSystems
    {
        return $this->memory->remember('sell-transport.favorite-systems', spl_object_id($owner), fn (): FavoriteSystems => $this->planning->favoriteSystemsOf($owner));
    }

    /**
     * @return list<ProductionStructure>
     */
    private function structuresOf(User $owner): array
    {
        return $this->memory->remember('sell-transport.structures', spl_object_id($owner), fn (): array => $this->planning->structuresOf($owner));
    }
}
