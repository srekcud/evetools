<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryUserSettings;
use App\Entity\User;
use App\Industry\Domain\RawMaterialSafetyMargin;
use App\Repository\IndustryUserSettingsRepository;

final readonly class ProjectRawMaterialSafetyMargins
{
    public function __construct(
        private IndustryUserSettingsRepository $settingsRepository,
    ) {
    }

    public function effectiveOf(IndustryProject $project): RawMaterialSafetyMargin
    {
        $projectPercent = $project->getRawMaterialSafetyMarginPercent();

        return null === $projectPercent ? $this->accountDefaultOf($project->getOwner()) : new RawMaterialSafetyMargin($projectPercent);
    }

    public function effectivePercentOf(IndustryProject $project): int
    {
        return $this->effectiveOf($project)->percent;
    }

    public function applyTo(IndustryProject $project): void
    {
        if ($project->isCompleted()) {
            return;
        }

        self::applyToTheRawMaterialsOf($project, $this->effectiveOf($project));
    }

    public function applyTheAccountDefaultTo(IndustryProject $project, IndustryUserSettings $ownerSettings): void
    {
        if ($project->isCompleted() || null !== $project->getRawMaterialSafetyMarginPercent()) {
            return;
        }

        self::applyToTheRawMaterialsOf($project, new RawMaterialSafetyMargin($ownerSettings->getRawMaterialSafetyMarginPercent()));
    }

    public static function applyToLine(IndustryProjectBomLine $line, RawMaterialSafetyMargin $margin): void
    {
        if (!$line->isJob()) {
            $line->changeSafetyMarginQuantity($margin->extraQuantityOn($line->getExactRequiredQuantity()));
        }
    }

    private function accountDefaultOf(User $user): RawMaterialSafetyMargin
    {
        $settings = $this->settingsRepository->findOneBy(['user' => $user]);

        return null === $settings ? RawMaterialSafetyMargin::none() : new RawMaterialSafetyMargin($settings->getRawMaterialSafetyMarginPercent());
    }

    private static function applyToTheRawMaterialsOf(IndustryProject $project, RawMaterialSafetyMargin $margin): void
    {
        foreach ($project->getBomItems() as $line) {
            self::applyToLine($line, $margin);
        }
    }
}
