<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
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
        return $project->getRawMaterialSafetyMargin() ?? $this->accountDefaultOf($project->getOwner());
    }

    public function accountDefaultOf(User $user): RawMaterialSafetyMargin
    {
        return $this->settingsRepository->findOneBy(['user' => $user])?->getRawMaterialSafetyMargin() ?? RawMaterialSafetyMargin::none();
    }

    public function applyTo(IndustryProject $project): void
    {
        if ($project->isCompleted()) {
            return;
        }

        $project->applyRawMaterialSafetyMargin($this->effectiveOf($project));
    }
}
