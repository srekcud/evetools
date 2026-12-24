<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\BlueprintEfficiency;
use App\Industry\Domain\Cost;
use App\Industry\Domain\EivMaterial;
use App\Industry\Domain\EstimatedItemValue;
use App\Industry\Domain\InstallCost;
use App\Industry\Domain\InventionAttempt;
use App\Industry\Domain\InventionExpectation;
use App\Industry\Domain\InventionOutcome;
use App\Industry\Domain\Isk;
use App\Industry\Domain\MissingData;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\PartialPrice;
use App\Industry\Domain\PlanRequest;
use App\Industry\Domain\PlanTarget;
use App\Industry\Domain\ProductionPlanner;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\RecipeMemory;
use App\Industry\Domain\Runs;

/**
 * Production cost of a product (spec R4 to R12): plan or marginal cost plan, structure and install cost of each job,
 * market cost of the bought items, and for a T2 the expected invention.
 */
final readonly class ProductionCostCalculator
{
    /** Install tax of an NPC station, used when no structure of the user can run the job (spec R6). */
    public const float NPC_STATION_FACILITY_TAX_RATE = 0.0025;

    /** One T1 blueprint copy of one run is consumed per invention attempt (spec R6). */
    private const int COPY_RUNS_PER_ATTEMPT = 1;

    /** One decryptor is consumed per invention attempt. */
    private const float DECRYPTORS_PER_ATTEMPT = 1.0;

    private ProductionPlanner $planner;

    public function __construct(
        private BlueprintCatalog $blueprints,
        private InventionCatalog $inventions,
        private MarketPrices $marketPrices,
        private AdjustedPrices $adjustedPrices,
        private SystemCostIndices $costIndices,
        private RigCategories $rigCategories,
        private ?StructureTotalCostComparator $structureTotalCostComparator = null,
        private ?MarketPrices $cachedMarketPrices = null,
    ) {
        $this->planner = new ProductionPlanner($blueprints);
    }

    /**
     * @return list<InventionRecipe>
     */
    public function relicsOf(int $productTypeId): array
    {
        return $this->inventions->relicsOf($productTypeId);
    }

    public function inventionRecipeOf(int $productTypeId, ?int $sourceBlueprintTypeId = null): ?InventionRecipe
    {
        return $this->inventions->inventionOf($productTypeId, $sourceBlueprintTypeId);
    }

    public function costOf(ProductionCostRequest $request): ProductionCost
    {
        $recipes = new RecipeMemory($this->blueprints);
        $recipe = self::recipeOf($request->productTypeId, $recipes);
        $selector = new StructureSelector($request->structures, $request->favoriteSystems, $this->costIndices, $this->structureTotalCostComparator, $request->selectionPolicy);
        $inventionRecipe = $request->inventionRecipe ?? $this->inventions->inventionOf($request->productTypeId, $request->inventionSourceTypeId);
        $invention = null === $inventionRecipe ? null : $this->inventionCost($inventionRecipe, $request, $selector, $recipes);
        $targetEfficiency = null === $invention
            ? $request->efficiency
            : new BlueprintEfficiency($invention->outcome->materialEfficiency, $invention->outcome->timeEfficiency);
        $materialModifiers = new StructureMaterialModifiers($selector, $this->rigCategories, $request->assignedStructures, $request->runs);
        $planRequest = new PlanRequest(
            [new PlanTarget($request->productTypeId, $request->runs, $targetEfficiency)],
            $materialModifiers,
            blacklist: $request->blacklist,
            blueprintCopyMaxRuns: $request->blueprintCopyMaxRuns,
        );

        [$leafQuantities, $jobs] = match ($request->mode) {
            CostMode::Plan => $this->planned($planRequest, $materialModifiers, $request, $recipes),
            CostMode::MarginalCost => $this->marginal($planRequest, $recipe, $materialModifiers, $request, $recipes),
        };

        $leaves = $this->leafCosts($leafQuantities, $request);
        $materialCost = self::sum(array_map(static fn (LeafCost $leaf): Cost => $leaf->cost, $leaves));
        $installCost = self::sum(array_map(static fn (JobCost $job): Cost => $job->installCost->total, $jobs));

        $totalCost = $materialCost->plus($installCost);
        if (null !== $invention) {
            $totalCost = $totalCost->plus($invention->total);
        }
        $producedQuantity = new Quantity($request->runs->value * $recipe->outputPerRun->value);

        return new ProductionCost(
            $leaves,
            $jobs,
            $materialCost,
            $installCost,
            $invention,
            $totalCost,
            $producedQuantity,
            $totalCost->times(1 / $producedQuantity->value),
        );
    }

    /**
     * Plan mode (R3): one JobCost per Job of the plan, whole runs.
     *
     * @return array{array<int, float>, list<JobCost>}
     */
    private function planned(PlanRequest $planRequest, StructureMaterialModifiers $materialModifiers, ProductionCostRequest $request, RecipeMemory $recipes): array
    {
        $plan = $this->planner->plan($planRequest, $recipes);

        $jobs = [];
        foreach ($plan->jobs as $job) {
            $recipe = self::recipeOf($job->productTypeId, $recipes);
            $jobs[] = $this->jobCost(
                $recipe,
                $job->runs->value,
                EstimatedItemValue::of($job->runs, $this->eivMaterials($recipe)),
                $materialModifiers->choiceFor($recipe),
                $request,
            );
        }

        return [array_map(static fn (Quantity $quantity): float => $quantity->value, $plan->leaves), $jobs];
    }

    /**
     * Marginal cost mode (D4b): the target for the requested runs, each intermediate pro rata of its fractional runs.
     *
     * @return array{array<int, float>, list<JobCost>}
     */
    private function marginal(PlanRequest $planRequest, Recipe $targetRecipe, StructureMaterialModifiers $materialModifiers, ProductionCostRequest $request, RecipeMemory $recipes): array
    {
        $marginalCostPlan = $this->planner->marginalCost($planRequest, $recipes);

        $jobs = [$this->jobCost(
            $targetRecipe,
            $request->runs->value,
            EstimatedItemValue::of($request->runs, $this->eivMaterials($targetRecipe)),
            $materialModifiers->choiceFor($targetRecipe),
            $request,
        )];
        foreach ($marginalCostPlan->fractionalRuns as $productTypeId => $fractionalRuns) {
            $recipe = self::recipeOf($productTypeId, $recipes);
            $jobs[] = $this->jobCost(
                $recipe,
                $fractionalRuns,
                EstimatedItemValue::of(new Runs(1), $this->eivMaterials($recipe))->times($fractionalRuns),
                $materialModifiers->choiceFor($recipe),
                $request,
            );
        }

        return [$marginalCostPlan->leaves, $jobs];
    }

    private function jobCost(Recipe $recipe, float $runs, Cost $estimatedItemValue, StructureChoice $structureChoice, ProductionCostRequest $request): JobCost
    {
        $solarSystemId = $request->favoriteSystems->systemOrFavorite($structureChoice->structure, $recipe->activity);

        return new JobCost(
            $recipe->productTypeId,
            $recipe->activity,
            $runs,
            $structureChoice,
            $solarSystemId,
            $this->installCost($recipe->activity, $estimatedItemValue, $structureChoice, $solarSystemId, $request->alphaClone),
        );
    }

    /**
     * Expected invention of the T2 blueprint copies (R8).
     */
    private function inventionCost(InventionRecipe $inventionRecipe, ProductionCostRequest $request, StructureSelector $selector, RecipeMemory $recipes): InventionCost
    {
        $settings = $request->invention
            ?? throw new \DomainException(\sprintf('Product %d is invented: its invention settings are required.', $request->productTypeId));
        $outcome = InventionOutcome::of($inventionRecipe->baseRuns, $settings->decryptor);

        $datacoresCost = self::sum($this->bought(self::quantitiesOf($inventionRecipe->datacores), $request));
        $decryptorCost = null === $settings->decryptor
            ? Cost::known(new Isk(0.0))
            : self::sum($this->bought([$settings->decryptor->typeId => self::DECRYPTORS_PER_ATTEMPT], $request));

        // Copying and invention pay on the manufacturing EIV of the copied, or invented, blueprint (R5).
        $inventionInstallCost = $this->installCostOutsidePlan(
            ActivityKind::Invention,
            EstimatedItemValue::of(new Runs(1), $this->eivMaterials(self::recipeOf($request->productTypeId, $recipes))),
            $selector,
            $request,
        );
        $copyInstallCost = null === $inventionRecipe->t1ProductTypeId
            ? null
            : $this->installCostOutsidePlan(
                ActivityKind::Copying,
                EstimatedItemValue::of(new Runs(self::COPY_RUNS_PER_ATTEMPT), $this->eivMaterials(self::recipeOf($inventionRecipe->t1ProductTypeId, $recipes))),
                $selector,
                $request,
            );
        $inventionAttemptCost = InventionAttempt::cost($datacoresCost, $decryptorCost, $inventionInstallCost);
        $attemptCost = null === $copyInstallCost ? $inventionAttemptCost : $inventionAttemptCost->plus($copyInstallCost->total);

        $chance = null === $inventionRecipe->baseProbability ? null : $settings->chanceOf($inventionRecipe->baseProbability);
        $unknownChanceReason = null === $inventionRecipe->baseProbability || $settings->skillsAreKnown()
            ? null
            : MissingData::inventorSkills($inventionRecipe->t1BlueprintTypeId);
        $expectation = InventionExpectation::of($inventionRecipe->t1BlueprintTypeId, $chance, $outcome, $attemptCost, $unknownChanceReason);

        return new InventionCost(
            $inventionRecipe,
            $chance,
            $outcome,
            $datacoresCost,
            $decryptorCost,
            $inventionInstallCost,
            $copyInstallCost,
            $attemptCost,
            $expectation->expectedAttempts($request->runs),
            $expectation->costForRuns($request->runs),
        );
    }

    /**
     * Install cost of a copying or invention job: no material at stake, so no product category in the selection.
     */
    private function installCostOutsidePlan(ActivityKind $activity, Cost $estimatedItemValue, StructureSelector $selector, ProductionCostRequest $request): InstallCost
    {
        $structureChoice = $selector->select($activity, null);

        return $this->installCost(
            $activity,
            $estimatedItemValue,
            $structureChoice,
            $request->favoriteSystems->systemOrFavorite($structureChoice->structure, $activity),
            $request->alphaClone,
        );
    }

    /**
     * Without structure, the job runs in an NPC station: NPC tax, no cost role bonus (R6).
     */
    private function installCost(ActivityKind $activity, Cost $estimatedItemValue, StructureChoice $structureChoice, ?int $solarSystemId, bool $alphaClone): InstallCost
    {
        $structure = $structureChoice->structure;
        $costIndex = null === $solarSystemId ? null : $this->costIndices->costIndexOf($solarSystemId, $activity);

        return null === $structure
            ? InstallCost::forJob($activity, $estimatedItemValue, $costIndex, Multiplier::one(), self::NPC_STATION_FACILITY_TAX_RATE, $alphaClone)
            : InstallCost::forJob($activity, $estimatedItemValue, $costIndex, $structure->installCostMultiplierFor($activity), $structure->facilityTaxRate, $alphaClone);
    }

    /**
     * The bought items, priced in one call to the market (R10).
     *
     * @param array<int, float> $quantities by typeId
     *
     * @return array<int, LeafCost> by typeId
     */
    private function leafCosts(array $quantities, ProductionCostRequest $request): array
    {
        $unitPrices = $this->marketPricesFor($request)->unitPricesFor($quantities);

        $leaves = [];
        foreach ($quantities as $typeId => $quantity) {
            $leaves[$typeId] = \array_key_exists($typeId, $unitPrices)
                ? new LeafCost($typeId, $quantity, $unitPrices[$typeId]->unitPrice, self::boughtCost($typeId, $quantity, $unitPrices[$typeId]))
                : new LeafCost($typeId, $quantity, null, Cost::unknown(MissingData::marketPrice($typeId)));
        }

        return $leaves;
    }

    private function marketPricesFor(ProductionCostRequest $request): MarketPrices
    {
        if (!$request->cachedPricesOnly) {
            return $this->marketPrices;
        }

        return $this->cachedMarketPrices ?? throw new \LogicException('Pricing on the synced order book only needs a cached market prices port.');
    }

    private static function boughtCost(int $typeId, float $quantity, WeightedPrice $weightedPrice): Cost
    {
        $cost = Cost::known(new Isk($quantity * $weightedPrice->unitPrice->amount));

        return $weightedPrice->coverage->isPartial()
            ? $cost->withPartialPrice(new PartialPrice($typeId, $weightedPrice->coverage))
            : $cost;
    }

    /**
     * @param array<int, float> $quantities by typeId
     *
     * @return array<int, Cost> by typeId
     */
    private function bought(array $quantities, ProductionCostRequest $request): array
    {
        return array_map(static fn (LeafCost $leaf): Cost => $leaf->cost, $this->leafCosts($quantities, $request));
    }

    /**
     * @return list<EivMaterial>
     */
    private function eivMaterials(Recipe $recipe): array
    {
        return array_map(
            fn (RecipeMaterial $material): EivMaterial => new EivMaterial(
                $material->typeId,
                $material->baseQuantityPerRun,
                $this->adjustedPrices->adjustedPriceOf($material->typeId),
            ),
            $recipe->materials,
        );
    }

    private static function recipeOf(int $productTypeId, RecipeMemory $recipes): Recipe
    {
        return $recipes->recipeFor($productTypeId)
            ?? throw new \DomainException(\sprintf('Product %d has no blueprint nor reaction: it cannot be built.', $productTypeId));
    }

    /**
     * @param list<RecipeMaterial> $materials
     *
     * @return array<int, float> by typeId
     */
    private static function quantitiesOf(array $materials): array
    {
        $quantities = [];
        foreach ($materials as $material) {
            $quantities[$material->typeId] = $material->baseQuantityPerRun->value;
        }

        return $quantities;
    }

    /**
     * @param array<Cost> $costs
     */
    private static function sum(array $costs): Cost
    {
        return array_reduce(
            $costs,
            static fn (Cost $sum, Cost $cost): Cost => $sum->plus($cost),
            Cost::known(new Isk(0.0)),
        );
    }
}
