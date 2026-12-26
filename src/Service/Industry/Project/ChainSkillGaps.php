<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Enum\IndustryActivityType;
use App\Industry\Application\InventionCatalog;
use App\Industry\Domain\MissingSkillsRule;
use App\Industry\Domain\SkillGap;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivitySkillRepository;
use App\Repository\Sde\InvTypeRepository;

final readonly class ChainSkillGaps
{
    public function __construct(
        private IndustryActivityProductRepository $activityProductRepository,
        private IndustryActivitySkillRepository $activitySkillRepository,
        private InvTypeRepository $typeRepository,
        private InventionCatalog $inventionCatalog,
        private ChainSkillHolders $holders,
    ) {
    }

    /**
     * @param list<ProjectChainNode> $nodes
     *
     * @return array<string, list<array{skillId: int, skillName: string|null, requiredLevel: int, heldLevel: int|null}>> node id => skills no candidate covers, absent when covered or unknown
     */
    public function of(IndustryProject $project, array $nodes): array
    {
        $steps = $this->stepsOf($nodes);
        if ([] === $steps) {
            return [];
        }

        $requirementsByNodeId = $this->requirementsOf($steps);
        if ([] === $requirementsByNodeId) {
            return [];
        }

        $assignedByNodeId = $this->holders->assignedTo($project, $nodes);
        $candidates = $this->holders->candidatesOf($project);

        $gapsByNodeId = [];
        foreach ($requirementsByNodeId as $nodeId => $requirements) {
            $coverage = MissingSkillsRule::uncoveredBy($requirements, $assignedByNodeId[$nodeId] ?? [], $candidates);
            if (null !== $coverage) {
                $gapsByNodeId[$nodeId] = $coverage->gaps;
            }
        }

        return $this->presented($gapsByNodeId);
    }

    /**
     * @param list<ProjectChainNode> $nodes
     *
     * @return array<string, array{blueprintTypeId: int, activityId: int}>
     */
    private function stepsOf(array $nodes): array
    {
        $steps = [];
        foreach ($nodes as $node) {
            if (null === $node->typeId || null === $node->activity) {
                continue;
            }
            $step = $this->stepOf($node->typeId, $node->activity);
            if (null !== $step) {
                $steps[$node->id] = $step;
            }
        }

        return $steps;
    }

    /**
     * @return array{blueprintTypeId: int, activityId: int}|null
     */
    private function stepOf(int $productTypeId, string $activity): ?array
    {
        if ('invention' === $activity) {
            $recipe = $this->inventionCatalog->inventionOf($productTypeId);

            return null === $recipe ? null : ['blueprintTypeId' => $recipe->t1BlueprintTypeId, 'activityId' => IndustryActivityType::Invention->value];
        }

        $activities = match ($activity) {
            'manufacturing' => [IndustryActivityType::Manufacturing, IndustryActivityType::Manufacturing],
            'reaction' => [IndustryActivityType::Reaction, IndustryActivityType::Reaction],
            'copy' => [IndustryActivityType::Manufacturing, IndustryActivityType::Copying],
            default => null,
        };
        if (null === $activities) {
            return null;
        }
        [$producerActivity, $skillActivity] = $activities;

        $producer = $this->activityProductRepository->findBlueprintForProduct($productTypeId, $producerActivity->value);

        return null === $producer ? null : ['blueprintTypeId' => $producer->getTypeId(), 'activityId' => $skillActivity->value];
    }

    /**
     * @param array<string, array{blueprintTypeId: int, activityId: int}> $steps
     *
     * @return array<string, list<array{skillId: int, level: int}>>
     */
    private function requirementsOf(array $steps): array
    {
        $blueprintIdsByActivity = [];
        foreach ($steps as $step) {
            $blueprintIdsByActivity[$step['activityId']][] = $step['blueprintTypeId'];
        }

        $skillsByActivity = [];
        foreach ($blueprintIdsByActivity as $activityId => $blueprintIds) {
            $skillsByActivity[$activityId] = $this->activitySkillRepository->findSkillsForBlueprints(array_values(array_unique($blueprintIds)), $activityId);
        }

        $requirements = [];
        foreach ($steps as $nodeId => $step) {
            $skills = $skillsByActivity[$step['activityId']][$step['blueprintTypeId']] ?? [];
            if ([] !== $skills) {
                $requirements[$nodeId] = $skills;
            }
        }

        return $requirements;
    }

    /**
     * @param array<string, list<SkillGap>> $gapsByNodeId
     *
     * @return array<string, list<array{skillId: int, skillName: string|null, requiredLevel: int, heldLevel: int|null}>>
     */
    private function presented(array $gapsByNodeId): array
    {
        if ([] === $gapsByNodeId) {
            return [];
        }

        $skillIds = [];
        foreach ($gapsByNodeId as $gaps) {
            foreach ($gaps as $gap) {
                $skillIds[$gap->skillId] = true;
            }
        }
        $skillTypes = $this->typeRepository->findByTypeIds(array_keys($skillIds));

        return array_map(
            static fn (array $gaps): array => array_map(
                static fn (SkillGap $gap): array => [
                    'skillId' => $gap->skillId,
                    'skillName' => isset($skillTypes[$gap->skillId]) ? $skillTypes[$gap->skillId]->getTypeName() : null,
                    'requiredLevel' => $gap->requiredLevel,
                    'heldLevel' => $gap->heldLevel,
                ],
                $gaps,
            ),
            $gapsByNodeId,
        );
    }
}
