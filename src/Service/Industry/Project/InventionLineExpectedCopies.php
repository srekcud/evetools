<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
use App\Industry\Domain\Decryptor;
use App\Industry\Domain\InventionAttempts;
use App\Industry\Domain\InventionCopiesConfidence;
use App\Industry\Domain\InventionSkills;
use App\Industry\Domain\Runs;

final readonly class InventionLineExpectedCopies
{
    public function __construct(
        private InventionCatalog $inventions,
        private Decryptors $decryptors,
        private ProjectInventorSkills $inventorSkills,
    ) {
    }

    public function of(IndustryProject $project, IndustryProjectBomLine $line): ?float
    {
        $attempts = $line->getRuns();
        if (null === $attempts) {
            return null;
        }
        $resolved = $this->resolve($project, $line);
        if (null === $resolved) {
            return null;
        }

        return InventionAttempts::expectedBlueprintCopies($attempts, $resolved['baseProbability'], $resolved['decryptor'], $resolved['skills']);
    }

    public function confidenceOf(IndustryProject $project, IndustryProjectBomLine $line): ?InventionCopiesConfidence
    {
        $attempts = $line->getRuns();
        if (null === $attempts) {
            return null;
        }
        $resolved = $this->resolve($project, $line);
        if (null === $resolved) {
            return null;
        }

        $runsToInvent = $this->runsToInvent($project, $line->getTypeId());
        if (0 === $runsToInvent) {
            return null;
        }

        return InventionAttempts::copiesConfidence(
            $attempts,
            new Runs($runsToInvent),
            $resolved['baseRuns'],
            $resolved['baseProbability'],
            $resolved['decryptor'],
            $resolved['skills'],
        );
    }

    private function runsToInvent(IndustryProject $project, int $productTypeId): int
    {
        $manufacturingRuns = 0;
        foreach ($project->getBomItems() as $bomLine) {
            $lineRuns = $bomLine->getRuns();
            if (null !== $lineRuns && IndustryProjectBomLine::ACTIVITY_MANUFACTURING === $bomLine->getActivityType() && $bomLine->getTypeId() === $productTypeId) {
                $manufacturingRuns += $lineRuns;
            }
        }

        $declaredRunsByProductTypeId = $project->declaredRunsByProductTypeId();
        $declaredRuns = \array_key_exists($productTypeId, $declaredRunsByProductTypeId) ? $declaredRunsByProductTypeId[$productTypeId] : 0;

        return $manufacturingRuns - min($declaredRuns, $manufacturingRuns);
    }

    /**
     * @return array{baseProbability: float, baseRuns: int, decryptor: ?Decryptor, skills: InventionSkills}|null
     */
    private function resolve(IndustryProject $project, IndustryProjectBomLine $line): ?array
    {
        if (IndustryProjectBomLine::ACTIVITY_INVENTION !== $line->getActivityType()) {
            return null;
        }

        $relicTypeId = $project->inventionSourcesByProductTypeId()[$line->getTypeId()] ?? null;
        $recipe = $this->inventions->inventionOf($line->getTypeId(), $relicTypeId);
        if (null === $recipe || null === $recipe->baseProbability || $recipe->baseProbability <= 0.0) {
            return null;
        }

        $decryptorTypeId = $project->inventionDecryptorsByProductTypeId()[$line->getTypeId()] ?? null;
        $decryptor = null === $decryptorTypeId ? null : $this->decryptors->ofType($decryptorTypeId);
        if (null !== $decryptorTypeId && null === $decryptor) {
            return null;
        }

        $skills = $this->inventorSkills->planningOf($project->getInventionInventor(), $line->getTypeId(), $relicTypeId)->skills;

        return ['baseProbability' => $recipe->baseProbability, 'baseRuns' => $recipe->baseRuns->value, 'decryptor' => $decryptor, 'skills' => $skills];
    }
}
