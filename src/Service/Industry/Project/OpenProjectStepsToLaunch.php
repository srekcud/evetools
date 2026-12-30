<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Memory\ReadScopeMemory;

class OpenProjectStepsToLaunch
{
    private const array SLOT_CATEGORY_OF_ACTIVITY = [
        'manufacturing' => 'manufacturing',
        'reaction' => 'reaction',
        'copy' => 'science',
        'invention' => 'science',
    ];

    public function __construct(
        private readonly IndustryProjectRepository $projectRepository,
        private readonly IndustryProjectBomLineRepository $bomLineRepository,
        private readonly ProjectContainerFulfillment $containerFulfillment,
        private readonly ProjectChainLoader $chainLoader,
        private readonly ReadScopeMemory $memory = new ReadScopeMemory(),
    ) {
    }

    /**
     * @param list<string> $slotCategories
     * @return array<string, StepToLaunch> the first step of each category that has one, oldest project first
     */
    public function firstStepsOf(User $user, array $slotCategories): array
    {
        return $this->memory->within(fn (): array => $this->readFirstStepsOf($user, $slotCategories));
    }

    /**
     * @param list<string> $slotCategories
     * @return array<string, StepToLaunch>
     */
    private function readFirstStepsOf(User $user, array $slotCategories): array
    {
        $projects = array_filter(
            $this->projectRepository->findOpenOfAcceptedParticipant($user),
            static fn (IndustryProject $project): bool => ProjectStatus::Draft !== $project->getStatus(),
        );
        usort($projects, static fn (IndustryProject $left, IndustryProject $right): int => $left->getCreatedAt() <=> $right->getCreatedAt());

        $steps = [];
        foreach ($projects as $project) {
            $steps += $this->firstStepsOfProject($project, array_values(array_diff($slotCategories, array_keys($steps))));
            if ([] === array_diff($slotCategories, array_keys($steps))) {
                break;
            }
        }

        return $steps;
    }

    /**
     * @param list<string> $slotCategories
     * @return array<string, StepToLaunch>
     */
    private function firstStepsOfProject(IndustryProject $project, array $slotCategories): array
    {
        $bomLines = array_values($project->getBomItems()->toArray());
        if (!array_any($bomLines, static fn (IndustryProjectBomLine $line): bool => $line->isJob() && \in_array(self::slotCategoryOf($line), $slotCategories, true))) {
            return [];
        }

        $this->bomLineRepository->loadLineCollectionsOfProject($project);

        $steps = [];
        $isWanted = static function (IndustryProjectBomLine $line) use (&$steps, $slotCategories): bool {
            return \in_array(self::slotCategoryOf($line), array_diff($slotCategories, array_keys($steps)), true);
        };

        foreach ($this->chainLoader->todoJobLinesOf($project, $bomLines, $this->containerFulfillment->of($project), $isWanted) as $line) {
            $slotCategory = self::slotCategoryOf($line) ?? throw new \LogicException('A wanted line has a slot category.');
            $steps[$slotCategory] = new StepToLaunch(
                $slotCategory,
                $project->getId()->toRfc4122(),
                $project->getName(),
                $line->getTypeId(),
                $line->getTypeName(),
                $line->getRuns() ?? throw new \LogicException('A line to launch has runs.'),
            );
            if (\count($steps) === \count($slotCategories)) {
                break;
            }
        }

        return $steps;
    }

    private static function slotCategoryOf(IndustryProjectBomLine $line): ?string
    {
        return self::SLOT_CATEGORY_OF_ACTIVITY[$line->getActivityType() ?? ''] ?? null;
    }
}
