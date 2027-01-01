<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\RigCategories;
use App\Industry\Application\UserProductionStructures;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\MaterialQuantity;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;

final readonly class LaunchedJobNeeds
{
    private const array JOB_GROUPS_CONSUMING_MATERIALS = ['component', 'final'];

    public function __construct(
        private BlueprintCatalog $blueprints,
        private UserProductionStructures $structures,
        private RigCategories $rigCategories,
    ) {
    }

    /**
     * @param array<IndustryProjectBomLine> $jobLines
     */
    public function of(IndustryProject $project, array $jobLines): LaunchedNeeds
    {
        $launchedLines = array_filter(
            $jobLines,
            static fn (IndustryProjectBomLine $line): bool => \in_array($line->getJobGroup(), self::JOB_GROUPS_CONSUMING_MATERIALS, true)
                && $line->getRuns() > 0
                && StartedJobConsumption::hasStartedRuns($line),
        );
        if ([] === $launchedLines) {
            return new LaunchedNeeds([], []);
        }

        $structuresById = array_column($this->structures->configuredBy($project->getOwner()->getId()?->toRfc4122() ?? throw new \LogicException('The owner of the project has no identifier.')), null, 'id');
        $needsByLineId = [];
        $materialTypeIdsByUnderivableLineId = [];
        foreach ($launchedLines as $line) {
            $recipe = $this->blueprints->recipeFor($line->getTypeId());
            if (null === $recipe) {
                continue;
            }

            $lineId = $line->getId()->toRfc4122();
            $needs = $this->needsOf($line, $recipe, $structuresById);
            if (null === $needs) {
                $materialTypeIdsByUnderivableLineId[$lineId] = array_map(static fn (RecipeMaterial $material): int => $material->typeId, $recipe->materials);
                continue;
            }
            $needsByLineId[$lineId] = $needs;
        }

        return new LaunchedNeeds($needsByLineId, $materialTypeIdsByUnderivableLineId);
    }

    /**
     * @param list<list<Runs>> $jobRunsLists
     *
     * @return list<array<int, int>>|null materials summed over the jobs of each list, rounded once per job
     */
    public function ofJobLists(IndustryProject $project, IndustryProjectBomLine $line, array $jobRunsLists): ?array
    {
        $recipe = $this->blueprints->recipeFor($line->getTypeId());
        if (null === $recipe) {
            return null;
        }

        $structuresById = $this->structuresOf($project);
        $totalsByList = [];
        foreach ($jobRunsLists as $jobRuns) {
            $totals = [];
            foreach ($jobRuns as $runs) {
                $needs = $this->needsForRuns($line, $recipe, $structuresById, $runs);
                if (null === $needs) {
                    return null;
                }
                foreach ($needs as $materialTypeId => $quantity) {
                    $totals[$materialTypeId] = ($totals[$materialTypeId] ?? 0) + $quantity;
                }
            }
            $totalsByList[] = $totals;
        }

        return $totalsByList;
    }

    /**
     * @return array<string, ProductionStructure>
     */
    private function structuresOf(IndustryProject $project): array
    {
        return array_column($this->structures->configuredBy($project->getOwner()->getId()?->toRfc4122() ?? throw new \LogicException('The owner of the project has no identifier.')), null, 'id');
    }

    /**
     * @param array<string, ProductionStructure> $structuresById
     *
     * @return array<int, int>|null
     */
    private function needsOf(IndustryProjectBomLine $line, Recipe $recipe, array $structuresById): ?array
    {
        $runs = new Runs($line->getRuns() ?? throw new \UnexpectedValueException(\sprintf('Job line %s has no runs.', $line->getId()->toRfc4122())));

        return $this->needsForRuns($line, $recipe, $structuresById, $runs);
    }

    /**
     * @param array<string, ProductionStructure> $structuresById
     *
     * @return array<int, int>|null
     */
    private function needsForRuns(IndustryProjectBomLine $line, Recipe $recipe, array $structuresById, Runs $runs): ?array
    {
        $isReaction = ActivityKind::Reaction === $recipe->activity;
        $materialEfficiency = $line->getMeLevel();
        $structureId = $line->getPlannedStructureId();
        if ((!$isReaction && null === $materialEfficiency) || (null !== $structureId && !isset($structuresById[$structureId]))) {
            return null;
        }

        $materialModifier = null === $structureId
            ? Multiplier::one()
            : $structuresById[$structureId]->materialMultiplierFor($recipe->activity, $this->rigCategories->categoryOf($recipe->productTypeId, $recipe->activity));

        $needs = [];
        foreach ($recipe->materials as $material) {
            $quantity = $isReaction
                ? MaterialQuantity::forReactionJob($material->baseQuantityPerRun, $runs, $materialModifier)
                : MaterialQuantity::forManufacturingJob($material->baseQuantityPerRun, $runs, new MaterialEfficiency($materialEfficiency), $materialModifier);
            $needs[$material->typeId] = $quantity->value;
        }

        return $needs;
    }
}
