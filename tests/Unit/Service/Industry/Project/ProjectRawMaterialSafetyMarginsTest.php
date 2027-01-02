<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryUserSettings;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Industry\Domain\RawMaterialSafetyMargin;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectRawMaterialSafetyMargins::class)]
#[Group('issue-2245')]
final class ProjectRawMaterialSafetyMarginsTest extends TestCase
{
    private const int ACCOUNT_DEFAULT_PERCENT = 5;

    public function testAProjectWithoutOverrideFollowsTheAccountDefaultOfItsOwner(): void
    {
        self::assertSame(self::ACCOUNT_DEFAULT_PERCENT, $this->margins(self::ACCOUNT_DEFAULT_PERCENT)->effectivePercentOf($this->project(null)));
    }

    public function testAProjectOverrideWinsOverTheAccountDefault(): void
    {
        self::assertSame(10, $this->margins(self::ACCOUNT_DEFAULT_PERCENT)->effectivePercentOf($this->project(10)));
    }

    public function testAnOwnerWithoutSettingsHasNoMargin(): void
    {
        self::assertSame(0, $this->margins(null)->effectivePercentOf($this->project(null)));
    }

    public function testTheEffectiveMarginIsAppliedToEachRawMaterialOnlyFromItsExactQuantity(): void
    {
        $project = $this->project(10);
        $tritanium = $this->rawMaterial(1_250)->changeSafetyMarginQuantity(63);
        $job = (new IndustryProjectBomLine())->setTypeId(2)->setTypeName('Job')->setIsJob(true)->setActivityType('manufacturing')->setRuns(5)->setRequiredQuantity(5);
        $project->addBomLine($tritanium);
        $project->addBomLine($job);

        $this->margins(self::ACCOUNT_DEFAULT_PERCENT)->applyTo($project);

        self::assertSame([1_375, 125, 5], [$tritanium->getRequiredQuantity(), $tritanium->getSafetyMarginQuantity(), $job->getRequiredQuantity()]);
    }

    public function testACompletedProjectKeepsItsQuantities(): void
    {
        $project = $this->project(10);
        $project->addBomLine($tritanium = $this->rawMaterial(1_250));
        $project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));

        $this->margins(self::ACCOUNT_DEFAULT_PERCENT)->applyTo($project);

        self::assertSame(1_250, $tritanium->getRequiredQuantity());
    }

    public function testTheAccountDefaultIsAppliedOnlyToAProjectThatFollowsIt(): void
    {
        $following = $this->project(null);
        $following->addBomLine($followingLine = $this->rawMaterial(1_250));
        $overridden = $this->project(20);
        $overridden->addBomLine($overriddenLine = $this->rawMaterial(1_250));
        $settings = (new IndustryUserSettings())->setRawMaterialSafetyMarginPercent(10);

        $margins = $this->margins(null);
        $margins->applyTheAccountDefaultTo($following, $settings);
        $margins->applyTheAccountDefaultTo($overridden, $settings);

        self::assertSame([1_375, 1_250], [$followingLine->getRequiredQuantity(), $overriddenLine->getRequiredQuantity()]);
    }

    public function testApplyingToALineLeavesAJobLineUntouched(): void
    {
        $job = (new IndustryProjectBomLine())->setTypeId(2)->setTypeName('Job')->setIsJob(true)->setActivityType('manufacturing')->setRuns(5)->setRequiredQuantity(5);

        ProjectRawMaterialSafetyMargins::applyToLine($job, new RawMaterialSafetyMargin(50));

        self::assertSame([5, 0], [$job->getRequiredQuantity(), $job->getSafetyMarginQuantity()]);
    }

    private function project(?int $overridePercent): IndustryProject
    {
        $project = new IndustryProject(new User());
        $project->changeProductionSettings($project->getProductionSettings()->withRawMaterialSafetyMarginPercent($overridePercent));

        return $project;
    }

    private function rawMaterial(int $requiredQuantity): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())->setTypeId(34)->setTypeName('Tritanium')->setIsJob(false)->setRequiredQuantity($requiredQuantity);
    }

    private function margins(?int $accountDefaultPercent): ProjectRawMaterialSafetyMargins
    {
        $settingsRepository = $this->createStub(IndustryUserSettingsRepository::class);
        $settingsRepository->method('findOneBy')->willReturn(null === $accountDefaultPercent ? null : (new IndustryUserSettings())->setRawMaterialSafetyMarginPercent($accountDefaultPercent));

        return new ProjectRawMaterialSafetyMargins($settingsRepository);
    }
}
