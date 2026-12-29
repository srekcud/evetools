<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\IndustryProject;
use App\Entity\ProjectProductionSettings;
use App\Entity\ProjectSaleSettings;
use App\Enum\PlanStatus;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1934')]
final class IndustryProjectSettingsPersistenceTest extends IntegrationTestCase
{
    private const int JITA_STRUCTURE_ID = 60003760;
    private const float MINIMUM_OUTSIDE_SAVING_IN_ISK = 125000.0;
    private const float STORED_MINIMUM_OUTSIDE_SAVING_IN_ISK = 250000.0;

    public function testSaleAndProductionSettingsSurviveAPersistAndAReadAfterClearingTheIdentityMap(): void
    {
        $workStations = ['manufacturing' => ['structureId' => '1042000000001', 'recommendedStructureId' => '1042000000002']];
        $project = (new IndustryProject())->setOwner($this->createUser());
        $project
            ->changeSaleSettings(ProjectSaleSettings::unset()->withFees(3.0, 4.5)->sellingAt(self::JITA_STRUCTURE_ID, 'Jita IV'))
            ->changeProductionSettings(
                ProjectProductionSettings::defaults()
                    ->withWorkStations($workStations)
                    ->withAcceptsOutsideFavoriteSystem(true)
                    ->withMinimumOutsideSaving(self::MINIMUM_OUTSIDE_SAVING_IN_ISK)
                    ->withExcludesInvention(true)
                    ->withProducerCharacterIds([90000007, 90000009])
                    ->withBlacklistGroupIds([334])
                    ->withBlacklistTypeIds([34, 35])
                    ->withLineRentalRatesOverride(['manufacturing' => 1.5]),
            );
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->reload($project);

        $saleSettings = $reloaded->getSaleSettings();
        self::assertSame([3.0, 4.5, self::JITA_STRUCTURE_ID, 'Jita IV'], [
            $saleSettings->getBrokerFeePercent(),
            $saleSettings->getSalesTaxPercent(),
            $saleSettings->getSellStructureId(),
            $saleSettings->getSellStructureName(),
        ]);
        $productionSettings = $reloaded->getProductionSettings();
        self::assertSame($workStations, $productionSettings->getWorkStations());
        self::assertTrue($productionSettings->isAcceptsOutsideFavoriteSystem());
        self::assertSame(self::MINIMUM_OUTSIDE_SAVING_IN_ISK, $productionSettings->getMinimumOutsideSaving());
        self::assertTrue($productionSettings->isExcludesInvention());
        self::assertSame([90000007, 90000009], $productionSettings->getProducerCharacterIds());
        self::assertSame([334], $productionSettings->getBlacklistGroupIds());
        self::assertSame([34, 35], $productionSettings->getBlacklistTypeIds());
        self::assertSame(['manufacturing' => 1.5], $productionSettings->getLineRentalRatesOverride());
        self::assertSame(PlanStatus::Ready, $reloaded->getPlanStatus());
        self::assertSame(3.0, $reloaded->getBrokerFeePercent());
        self::assertSame($workStations, $reloaded->getWorkStations());
    }

    public function testAFreshProjectIsReadBackWithTheDefaultSettings(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser());
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->reload($project);

        self::assertNull($reloaded->getSaleSettings()->getBrokerFeePercent());
        self::assertSame([], $reloaded->getProductionSettings()->getWorkStations());
        self::assertSame(IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING, $reloaded->getProductionSettings()->getMinimumOutsideSaving());
        self::assertNull($reloaded->getProductionSettings()->getProducerCharacterIds());
        self::assertSame(PlanStatus::Ready, $reloaded->getPlanStatus());
    }

    public function testARowWhoseSaleColumnsAreAllNullIsReadBackAsNonNullSaleSettingsWithNullValues(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser());
        $project->changeSaleSettings(ProjectSaleSettings::unset()->withFees(3.0, 4.5)->sellingAt(self::JITA_STRUCTURE_ID, 'Jita IV'));
        $this->em->persist($project);
        $this->flushAndClear();
        $this->updateRow($project, 'broker_fee_percent = NULL, sales_tax_percent = NULL, sell_structure_id = NULL, sell_structure_name = NULL, minimum_outside_saving = ' . self::STORED_MINIMUM_OUTSIDE_SAVING_IN_ISK);

        $reloaded = $this->reload($project);

        $saleSettings = $reloaded->getSaleSettings();
        self::assertInstanceOf(ProjectSaleSettings::class, $saleSettings);
        self::assertNull($saleSettings->getBrokerFeePercent());
        self::assertNull($saleSettings->getSalesTaxPercent());
        self::assertNull($saleSettings->getSellStructureId());
        self::assertNull($saleSettings->getSellStructureName());
        self::assertSame(self::STORED_MINIMUM_OUTSIDE_SAVING_IN_ISK, $reloaded->getProductionSettings()->getMinimumOutsideSaving());
    }

    public function testARowWithADuplicateTypeBlacklistIsReadBackAsStoredWithoutException(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser());
        $this->em->persist($project);
        $this->flushAndClear();
        $this->updateRow($project, "blacklist_type_ids = '[34,34]'::json, blacklist_group_ids = '[0,334,334]'::json");

        $reloaded = $this->reload($project);

        self::assertSame([34, 34], $reloaded->getProductionSettings()->getBlacklistTypeIds());
        self::assertSame([0, 334, 334], $reloaded->getProductionSettings()->getBlacklistGroupIds());
        self::assertSame([34, 34], $reloaded->getBlacklistTypeIds());
    }

    public function testASqlUpdateOfAColumnIsSeenByTheProjectAfterARefreshWithoutException(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser());
        $project
            ->changeSaleSettings(ProjectSaleSettings::unset()->withFees(3.0, 4.5))
            ->changeProductionSettings(ProjectProductionSettings::defaults()->withMinimumOutsideSaving(self::MINIMUM_OUTSIDE_SAVING_IN_ISK)->withBlacklistTypeIds([34]));
        $this->em->persist($project);
        $this->em->flush();
        $this->updateRow($project, "broker_fee_percent = 7.5, minimum_outside_saving = " . self::STORED_MINIMUM_OUTSIDE_SAVING_IN_ISK . ", blacklist_type_ids = '[35,36]'::json, plan_status = 'failed', plan_error = 'boom'");

        $this->em->refresh($project);

        self::assertSame([7.5, 4.5], [$project->getSaleSettings()->getBrokerFeePercent(), $project->getSaleSettings()->getSalesTaxPercent()]);
        self::assertSame(self::STORED_MINIMUM_OUTSIDE_SAVING_IN_ISK, $project->getProductionSettings()->getMinimumOutsideSaving());
        self::assertSame([35, 36], $project->getProductionSettings()->getBlacklistTypeIds());
        self::assertSame(PlanStatus::Failed, $project->getPlanStatus());
        self::assertSame('boom', $project->getPlanError());
    }

    public function testAComputingPlanIsReadBackAsTheComputingEnumWithItsPendingRequest(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser());
        $project->requestPlanComputation('a', ['manufacturing' => 'S1'], [34], [10000002 => 'jita']);
        $this->em->persist($project);
        $this->flushAndClear();

        $reloaded = $this->reload($project);

        self::assertSame(PlanStatus::Computing, $reloaded->getPlanStatus());
        self::assertTrue($reloaded->isAwaitingPlanComputation('a'));
        self::assertSame(['manufacturing' => 'S1'], $reloaded->getPendingPlanWorkStations());
        self::assertSame([34], $reloaded->getPendingPlanBlacklistTypeIds());
    }

    public function testARowStoredAsComputingIsReadBackAsTheComputingEnum(): void
    {
        $project = (new IndustryProject())->setOwner($this->createUser());
        $this->em->persist($project);
        $this->flushAndClear();
        $this->updateRow($project, "plan_status = 'computing', pending_plan = '{\"requestId\":\"r1\",\"workStations\":{},\"blacklistTypeIds\":null,\"markets\":{}}'::json");

        $reloaded = $this->reload($project);

        self::assertSame(PlanStatus::Computing, $reloaded->getPlanStatus());
        self::assertTrue($reloaded->isAwaitingPlanComputation('r1'));
    }

    private function reload(IndustryProject $project): IndustryProject
    {
        $this->em->clear();
        $reloaded = $this->em->find(IndustryProject::class, $project->getId());
        self::assertInstanceOf(IndustryProject::class, $reloaded);

        return $reloaded;
    }

    private function updateRow(IndustryProject $project, string $assignments): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE industry_projects SET ' . $assignments . ' WHERE id = :id',
            ['id' => $project->getId()->toRfc4122()],
        );
    }
}
