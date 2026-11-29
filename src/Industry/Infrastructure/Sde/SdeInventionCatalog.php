<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

use App\Entity\Sde\IndustryActivityProduct;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Repository\Sde\IndustryActivityMaterialRepository;
use App\Repository\Sde\IndustryActivityProductRepository;

final readonly class SdeInventionCatalog implements InventionCatalog
{
    private const int ACTIVITY_MANUFACTURING = 1;
    private const int ACTIVITY_INVENTION = 8;
    private const int RELICS_CONSUMED_PER_ATTEMPT = 1;

    public function __construct(
        private IndustryActivityProductRepository $activityProductRepository,
        private IndustryActivityMaterialRepository $activityMaterialRepository,
    ) {
    }

    public function relicsOf(int $t2ProductTypeId): array
    {
        $sources = $this->sourcesOf($t2ProductTypeId);
        $relics = [];
        foreach ($sources as $source) {
            $recipe = $this->recipeFrom($source);
            if (null === $recipe->t1ProductTypeId) {
                $relics[] = $recipe;
            }
        }

        return $relics;
    }

    public function inventionOf(int $t2ProductTypeId, ?int $sourceBlueprintTypeId = null): ?InventionRecipe
    {
        if (null !== $sourceBlueprintTypeId) {
            foreach ($this->sourcesOf($t2ProductTypeId) as $source) {
                if ($source->getTypeId() === $sourceBlueprintTypeId) {
                    return $this->recipeFrom($source);
                }
            }

            throw new \InvalidArgumentException(\sprintf('Blueprint %d does not invent product %d.', $sourceBlueprintTypeId, $t2ProductTypeId));
        }

        $t2Manufacturing = $this->activityProductRepository->findBlueprintForProduct($t2ProductTypeId, self::ACTIVITY_MANUFACTURING);
        if (null === $t2Manufacturing) {
            return null;
        }

        $invention = $this->activityProductRepository->findBlueprintForProduct($t2Manufacturing->getTypeId(), self::ACTIVITY_INVENTION);

        return null === $invention ? null : $this->recipeFrom($invention);
    }

    /**
     * @return list<IndustryActivityProduct>
     */
    private function sourcesOf(int $t2ProductTypeId): array
    {
        $t2Manufacturing = $this->activityProductRepository->findBlueprintForProduct($t2ProductTypeId, self::ACTIVITY_MANUFACTURING);

        return null === $t2Manufacturing ? [] : $this->activityProductRepository->findInventionSourcesOf($t2Manufacturing->getTypeId());
    }

    private function recipeFrom(IndustryActivityProduct $invention): InventionRecipe
    {
        $t1BlueprintTypeId = $invention->getTypeId();
        $t1Manufacturing = $this->activityProductRepository->findOneBy(['typeId' => $t1BlueprintTypeId, 'activityId' => self::ACTIVITY_MANUFACTURING]);

        $datacores = [];
        foreach ($this->activityMaterialRepository->findByBlueprintAndActivity($t1BlueprintTypeId, self::ACTIVITY_INVENTION) as $datacore) {
            $datacores[] = new RecipeMaterial($datacore->getMaterialTypeId(), new Quantity($datacore->getQuantity()));
        }
        if (null === $t1Manufacturing) {
            $datacores[] = new RecipeMaterial($t1BlueprintTypeId, new Quantity(self::RELICS_CONSUMED_PER_ATTEMPT));
        }

        return new InventionRecipe(
            $t1BlueprintTypeId,
            $t1Manufacturing?->getProductTypeId(),
            $invention->getProbability(),
            new Runs($invention->getQuantity()),
            $datacores,
        );
    }
}
