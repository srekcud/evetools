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
use Symfony\Contracts\Service\ResetInterface;

final class SdeInventionCatalog implements InventionCatalog, ResetInterface
{
    private const int ACTIVITY_MANUFACTURING = 1;
    private const int ACTIVITY_INVENTION = 8;
    private const int RELICS_CONSUMED_PER_ATTEMPT = 1;

    /** @var array<int, list<InventionRecipe>> by T2 product type id, the default recipe first */
    private array $preloadedRecipes = [];

    public function __construct(
        private readonly IndustryActivityProductRepository $activityProductRepository,
        private readonly IndustryActivityMaterialRepository $activityMaterialRepository,
    ) {
    }

    public function reset(): void
    {
        $this->preloadedRecipes = [];
    }

    public function preload(array $t2ProductTypeIds): void
    {
        $missingProductTypeIds = array_values(array_diff(array_unique($t2ProductTypeIds), array_keys($this->preloadedRecipes)));
        if ([] === $missingProductTypeIds) {
            return;
        }

        $t2Blueprints = $this->activityProductRepository->findBlueprintTypeIdsByProduct($missingProductTypeIds, self::ACTIVITY_MANUFACTURING);
        $sourcesByT2Blueprint = $this->activityProductRepository->findInventionSourcesOfMany(array_values(array_unique($t2Blueprints)));
        $sourceBlueprintTypeIds = [];
        foreach ($sourcesByT2Blueprint as $sources) {
            foreach ($sources as $source) {
                $sourceBlueprintTypeIds[] = $source->getTypeId();
            }
        }
        $sourceBlueprintTypeIds = array_values(array_unique($sourceBlueprintTypeIds));
        $t1Manufacturing = $this->activityProductRepository->findManufacturingProductsOfBlueprints($sourceBlueprintTypeIds);
        $datacoresBySource = $this->activityMaterialRepository->findMaterialsForBlueprints($sourceBlueprintTypeIds, [self::ACTIVITY_INVENTION]);

        foreach ($missingProductTypeIds as $productTypeId) {
            $recipes = [];
            $sources = isset($t2Blueprints[$productTypeId]) ? ($sourcesByT2Blueprint[$t2Blueprints[$productTypeId]] ?? []) : [];
            foreach ($sources as $source) {
                $recipes[] = $this->recipeOf($source, $t1Manufacturing[$source->getTypeId()] ?? null, $datacoresBySource[$source->getTypeId()] ?? []);
            }
            $this->preloadedRecipes[$productTypeId] = $recipes;
        }
    }

    public function relicsOf(int $t2ProductTypeId): array
    {
        if (isset($this->preloadedRecipes[$t2ProductTypeId])) {
            return array_values(array_filter(
                $this->preloadedRecipes[$t2ProductTypeId],
                static fn (InventionRecipe $recipe): bool => null === $recipe->t1ProductTypeId,
            ));
        }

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
        if (isset($this->preloadedRecipes[$t2ProductTypeId])) {
            return $this->preloadedInventionOf($this->preloadedRecipes[$t2ProductTypeId], $t2ProductTypeId, $sourceBlueprintTypeId);
        }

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

    /**
     * @param list<InventionRecipe> $recipes
     */
    private function preloadedInventionOf(array $recipes, int $t2ProductTypeId, ?int $sourceBlueprintTypeId): ?InventionRecipe
    {
        if (null === $sourceBlueprintTypeId) {
            return $recipes[0] ?? null;
        }

        foreach ($recipes as $recipe) {
            if ($recipe->t1BlueprintTypeId === $sourceBlueprintTypeId) {
                return $recipe;
            }
        }

        throw new \InvalidArgumentException(\sprintf('Blueprint %d does not invent product %d.', $sourceBlueprintTypeId, $t2ProductTypeId));
    }

    private function recipeFrom(IndustryActivityProduct $invention): InventionRecipe
    {
        $t1BlueprintTypeId = $invention->getTypeId();
        $datacores = [];
        foreach ($this->activityMaterialRepository->findByBlueprintAndActivity($t1BlueprintTypeId, self::ACTIVITY_INVENTION) as $datacore) {
            $datacores[] = ['materialTypeId' => $datacore->getMaterialTypeId(), 'quantity' => $datacore->getQuantity()];
        }

        return $this->recipeOf(
            $invention,
            $this->activityProductRepository->findOneBy(['typeId' => $t1BlueprintTypeId, 'activityId' => self::ACTIVITY_MANUFACTURING]),
            $datacores,
        );
    }

    /**
     * @param list<array{materialTypeId: int, quantity: int}> $datacoreRows
     */
    private function recipeOf(IndustryActivityProduct $invention, ?IndustryActivityProduct $t1Manufacturing, array $datacoreRows): InventionRecipe
    {
        $t1BlueprintTypeId = $invention->getTypeId();
        $datacores = [];
        foreach ($datacoreRows as $datacore) {
            $datacores[] = new RecipeMaterial($datacore['materialTypeId'], new Quantity($datacore['quantity']));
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
