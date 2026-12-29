<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProject;
use App\Entity\ProjectProductionSettings;
use App\Entity\ProjectSaleSettings;
use App\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProject::class)]
#[Group('issue-1934')]
final class IndustryProjectSettingsChangeTest extends TestCase
{
    private const int JITA_STRUCTURE_ID = 60003760;
    private const float MINIMUM_OUTSIDE_SAVING_IN_ISK = 125000.0;

    public function testANewProjectHoldsUnsetSaleSettingsAndDefaultProductionSettings(): void
    {
        $project = new IndustryProject(new User());

        self::assertNull($project->getSaleSettings()->getBrokerFeePercent());
        self::assertNull($project->getSaleSettings()->getSellStructureId());
        self::assertSame([], $project->getProductionSettings()->getBlacklistTypeIds());
        self::assertSame(IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING, $project->getProductionSettings()->getMinimumOutsideSaving());
    }

    public function testChangingTheSaleSettingsIsReadBackByTheSaleGettersOfTheProject(): void
    {
        $project = new IndustryProject(new User());

        $project->changeSaleSettings(ProjectSaleSettings::unset()->withFees(3.0, 4.5)->sellingAt(self::JITA_STRUCTURE_ID, 'Jita IV'));

        self::assertSame(3.0, $project->getBrokerFeePercent());
        self::assertSame(4.5, $project->getSalesTaxPercent());
        self::assertSame(self::JITA_STRUCTURE_ID, $project->getSellStructureId());
        self::assertSame('Jita IV', $project->getSellStructureName());
        self::assertSame([3.0, 4.5], [$project->getSaleSettings()->getBrokerFeePercent(), $project->getSaleSettings()->getSalesTaxPercent()]);
    }

    public function testChangingTheProductionSettingsIsReadBackByTheProductionGettersOfTheProject(): void
    {
        $workStations = ['manufacturing' => ['structureId' => '1042000000001', 'recommendedStructureId' => null]];
        $project = new IndustryProject(new User());

        $project->changeProductionSettings(
            ProjectProductionSettings::defaults()
                ->withWorkStations($workStations)
                ->withAcceptsOutsideFavoriteSystem(true)
                ->withMinimumOutsideSaving(self::MINIMUM_OUTSIDE_SAVING_IN_ISK)
                ->withExcludesInvention(true)
                ->withProducerCharacterIds([90000007])
                ->withBlacklistGroupIds([334])
                ->withBlacklistTypeIds([34, 34, 35])
                ->withLineRentalRatesOverride(['manufacturing' => 1.5]),
        );

        self::assertSame($workStations, $project->getWorkStations());
        self::assertTrue($project->isAcceptsOutsideFavoriteSystem());
        self::assertSame(self::MINIMUM_OUTSIDE_SAVING_IN_ISK, $project->getMinimumOutsideSaving());
        self::assertTrue($project->isExcludesInvention());
        self::assertSame([90000007], $project->getProducerCharacterIds());
        self::assertSame([334], $project->getBlacklistGroupIds());
        self::assertSame([34, 35], $project->getBlacklistTypeIds());
        self::assertSame(['manufacturing' => 1.5], $project->getLineRentalRatesOverride());
    }

    public function testChangingTheSaleSettingsDoesNotTouchTheProductionSettings(): void
    {
        $project = (new IndustryProject(new User()))
            ->changeProductionSettings(ProjectProductionSettings::defaults()->withBlacklistTypeIds([34]));

        $project->changeSaleSettings(ProjectSaleSettings::unset()->withFees(3.0, 4.5));

        self::assertSame([34], $project->getBlacklistTypeIds());
    }

    public function testChangingTheProductionSettingsDoesNotTouchTheSaleSettings(): void
    {
        $project = (new IndustryProject(new User()))
            ->changeSaleSettings(ProjectSaleSettings::unset()->withFees(3.0, 4.5));

        $project->changeProductionSettings(ProjectProductionSettings::defaults()->withBlacklistTypeIds([34]));

        self::assertSame([3.0, 4.5], [$project->getBrokerFeePercent(), $project->getSalesTaxPercent()]);
    }

    public function testTheChangeMethodsReturnTheProjectSoThatTheyCanBeChained(): void
    {
        $project = new IndustryProject(new User());

        $returned = $project
            ->changeSaleSettings(ProjectSaleSettings::unset()->withFees(3.0, 4.5))
            ->changeProductionSettings(ProjectProductionSettings::defaults()->withExcludesInvention(true));

        self::assertSame($project, $returned);
        self::assertSame(3.0, $project->getBrokerFeePercent());
        self::assertTrue($project->isExcludesInvention());
    }

    public function testPuttingThePreviousProductionSettingsBackRestoresEveryValueOfTheProject(): void
    {
        $project = (new IndustryProject(new User()))->changeProductionSettings(
            ProjectProductionSettings::defaults()->withBlacklistGroupIds([334])->withBlacklistTypeIds([34])->withExcludesInvention(true),
        );
        $previous = $project->getProductionSettings();

        $project->changeProductionSettings($previous->withBlacklistTypeIds([34, 1001])->withExcludesInvention(false));
        self::assertSame([34, 1001], $project->getBlacklistTypeIds());
        self::assertFalse($project->isExcludesInvention());

        $project->changeProductionSettings($previous);

        self::assertSame([334], $project->getBlacklistGroupIds());
        self::assertSame([34], $project->getBlacklistTypeIds());
        self::assertTrue($project->isExcludesInvention());
    }

    public function testPuttingThePreviousSaleSettingsBackRestoresTheFeesAndTheSellStructure(): void
    {
        $project = (new IndustryProject(new User()))->changeSaleSettings(
            ProjectSaleSettings::unset()->withFees(3.0, 4.5)->sellingAt(self::JITA_STRUCTURE_ID, 'Jita IV'),
        );
        $previous = $project->getSaleSettings();

        $project->changeSaleSettings($previous->withFees(80.0, 10.0)->sellingNowhere());
        self::assertSame([80.0, 10.0, null], [$project->getBrokerFeePercent(), $project->getSalesTaxPercent(), $project->getSellStructureId()]);

        $project->changeSaleSettings($previous);

        self::assertSame([3.0, 4.5, self::JITA_STRUCTURE_ID, 'Jita IV'], [
            $project->getBrokerFeePercent(),
            $project->getSalesTaxPercent(),
            $project->getSellStructureId(),
            $project->getSellStructureName(),
        ]);
    }

    public function testTwoProjectsDoNotShareTheirSettings(): void
    {
        $first = (new IndustryProject(new User()))->changeProductionSettings(ProjectProductionSettings::defaults()->withBlacklistTypeIds([34]));
        $second = new IndustryProject(new User());

        self::assertSame([34], $first->getBlacklistTypeIds());
        self::assertSame([], $second->getBlacklistTypeIds());
    }
}
