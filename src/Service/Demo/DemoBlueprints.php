<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\OwnedBlueprint;
use App\Enum\IndustryActivityType;
use App\Repository\Sde\IndustryActivityProductRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoBlueprints
{
    private const int ORIGINAL_QUANTITY = -1;
    private const int ORIGINAL_RUNS = -1;
    private const int ORIGINAL_MATERIAL_EFFICIENCY = 10;
    private const int ORIGINAL_TIME_EFFICIENCY = 20;
    private const int COPY_RUNS = 10;
    private const int COPY_MATERIAL_EFFICIENCY = 2;
    private const int COPY_TIME_EFFICIENCY = 4;
    private const string HANGAR_FLAG = 'Hangar';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private IndustryActivityProductRepository $productRepository,
    ) {
    }

    /**
     * @param list<IndustryProject> $projects
     */
    public function seed(DemoWorld $world, array $projects): void
    {
        $blueprintTypeIds = $this->blueprintTypeIdsOf($projects);
        $inventedBlueprintTypeIds = $this->productRepository->findInventedBlueprintIds($blueprintTypeIds);
        $now = new \DateTimeImmutable();

        foreach ($blueprintTypeIds as $index => $blueprintTypeId) {
            $isCopy = isset($inventedBlueprintTypeIds[$blueprintTypeId]);
            $this->entityManager->persist((new OwnedBlueprint())
                ->setItemId(DemoCast::FIRST_BLUEPRINT_ITEM_ID + $index)
                ->setTypeId($blueprintTypeId)
                ->setLocationId(DemoCast::ASSEMBLY_STRUCTURE_ID)
                ->setLocationFlag(self::HANGAR_FLAG)
                ->setQuantity($isCopy ? OwnedBlueprint::COPY_QUANTITY : self::ORIGINAL_QUANTITY)
                ->setMaterialEfficiency($isCopy ? self::COPY_MATERIAL_EFFICIENCY : self::ORIGINAL_MATERIAL_EFFICIENCY)
                ->setTimeEfficiency($isCopy ? self::COPY_TIME_EFFICIENCY : self::ORIGINAL_TIME_EFFICIENCY)
                ->setRuns($isCopy ? self::COPY_RUNS : self::ORIGINAL_RUNS)
                ->setCharacter($world->character($index))
                ->setSyncedAt($now));
        }
        $this->entityManager->flush();
    }

    /**
     * @param list<IndustryProject> $projects
     *
     * @return list<int>
     */
    private function blueprintTypeIdsOf(array $projects): array
    {
        $blueprintTypeIds = [];
        foreach ($projects as $project) {
            foreach ($project->getBomItems() as $line) {
                if (!$line->isManufacturingOrReactionJob()) {
                    continue;
                }
                $blueprintTypeId = $this->blueprintTypeIdOf($line);
                $blueprintTypeIds[$blueprintTypeId] = $blueprintTypeId;
            }
        }

        return array_values($blueprintTypeIds);
    }

    private function blueprintTypeIdOf(IndustryProjectBomLine $line): int
    {
        $activity = match ($line->getActivityType()) {
            'manufacturing' => IndustryActivityType::Manufacturing,
            'reaction' => IndustryActivityType::Reaction,
            default => throw new \LogicException(sprintf('No industry activity for the job line of type %d.', $line->getTypeId())),
        };

        return $this->productRepository->findBlueprintForProduct($line->getTypeId(), $activity->value)?->getTypeId()
            ?? throw new \LogicException(sprintf('No blueprint produces type %d: run "make sde-import" first.', $line->getTypeId()));
    }
}
