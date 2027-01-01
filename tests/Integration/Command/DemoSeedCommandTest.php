<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Command\DemoSeedCommand;
use App\Command\SeedPlanetaryCommand;
use App\Entity\CachedCharacterSkill;
use App\Entity\CorpAssetVisibility;
use App\Entity\CorporationMiningExtraction;
use App\Entity\MiningOperation;
use App\Entity\MoonComposition;
use App\Entity\ReprocessingProfile;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectSale;
use App\Entity\IndustryStructureConfig;
use App\Entity\PlanetaryColony;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Entity\UserLedgerSettings;
use App\Enum\ContributionType;
use App\Enum\MiningOperationMemberStatus;
use App\Enum\MiningOperationStatus;
use App\Enum\ProjectStatus;
use App\Service\Demo\DemoCast;
use App\Service\ESI\CharacterService;
use App\Service\Industry\Blueprint\BlueprintLibraryReader;
use App\Service\Industry\SellOrders\ProjectSellOrdersReader;
use App\Service\Industry\StockpileService;
use App\Enum\OrderPositionState;
use App\Service\Demo\DemoFinances;
use App\Service\Demo\DemoIndustry;
use App\Service\MoonChunk\MoonChunkValuer;
use App\Service\MoonChunk\MoonChunkValueReader;
use App\Service\Industry\SlotTrackerService;
use App\Service\Industry\Skills\SkillGainEstimator;
use App\Service\Planetary\PlanetaryInputNeedsCalculator;
use App\Service\Planetary\PlanetarySlotCalculator;
use App\Repository\CachedCharacterSkillRepository;
use App\Service\Industry\InventorSkills;
use App\Service\Industry\SalesFees\SellerSalesFeesResolver;
use App\Service\Industry\Project\ProjectDistributionService;
use App\Service\Industry\Project\ProjectStationQuantities;
use App\Service\Industry\Project\ProjectSurplusBuilder;
use App\Service\Industry\Project\ProjectSurplusLine;
use App\Service\Industry\Project\ProjectSurplusSource;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Attribute\When;

#[CoversClass(DemoSeedCommand::class)]
#[Group('issue-1911')]
final class DemoSeedCommandTest extends IntegrationTestCase
{
    private const int COMPONENT_TYPE_ID = 11399;
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int MEXALLON = 36;
    private const int FIXTURE_CATEGORY_ID = 999_911_001;
    private const int FIXTURE_GROUP_ID = 999_911_002;
    private const int BLUEPRINT_ID_OFFSET = 900_000_000;
    private const float UNIT_PRICE = 100.0;
    private const float BILL_OF_MATERIALS_PRICE = 0.08;
    private const int ACTIVE_SOLD_UNITS_AT_FIXTURE_PRICES = 5;
    private const array BILL_OF_MATERIALS_TYPE_IDS = [self::TRITANIUM, self::PYERITE, self::MEXALLON];
    private const int SCIENCE_GROUP_ID = 270;
    private const int FIRST_SCIENCE_SKILL = 999_911_101;
    private const int SECOND_SCIENCE_SKILL = 999_911_102;
    private const int ENCRYPTION_SKILL = 21791;
    private const int T1_BLUEPRINT_ID = 999_911_201;
    private const float BASE_INVENTION_PROBABILITY = 0.34;
    private const int INVENTION_ACTIVITY_ID = 8;
    private const array SKILLS_KNOWN_BY_EACH_OWNER_CHARACTER = [self::FIRST_SCIENCE_SKILL, self::SECOND_SCIENCE_SKILL, self::ENCRYPTION_SKILL, CachedCharacterSkill::SKILL_ACCOUNTING, CachedCharacterSkill::SKILL_BROKER_RELATIONS];
    private const int SKILL_RANK = 2;
    private const array RANK_BY_SKILL_ID = [CachedCharacterSkill::SKILL_MASS_PRODUCTION => 3, CachedCharacterSkill::SKILL_ADVANCED_MASS_PRODUCTION => 8];
    private const int MASS_PRODUCTION_LEVEL_5_RANK_3_POINTS = 768_000;
    private const int ADVANCED_MASS_PRODUCTION_LEVEL_4_RANK_8_POINTS = 924_026;
    private const array MAX_SLOTS_BY_CATEGORY = ['manufacturing' => 10, 'reaction' => 8, 'science' => 10];
    private const array SDE_SKILLS = [
        CachedCharacterSkill::SKILL_ACCOUNTING, CachedCharacterSkill::SKILL_BROKER_RELATIONS, CachedCharacterSkill::SKILL_INDUSTRY,
        CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, CachedCharacterSkill::SKILL_MASS_PRODUCTION, CachedCharacterSkill::SKILL_ADVANCED_MASS_PRODUCTION,
        CachedCharacterSkill::SKILL_LABORATORY_OPERATION, CachedCharacterSkill::SKILL_ADVANCED_LABORATORY_OPERATION, CachedCharacterSkill::SKILL_REACTIONS,
        CachedCharacterSkill::SKILL_MASS_REACTIONS, CachedCharacterSkill::SKILL_ADVANCED_REACTIONS, CachedCharacterSkill::SKILL_SCIENCE,
        CachedCharacterSkill::SKILL_RESEARCH, CachedCharacterSkill::SKILL_METALLURGY, CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION,
        CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES,
    ];
    private const int RANK_ATTRIBUTE_ID = 275;
    private const int PRIMARY_ATTRIBUTE_ID = 180;
    private const int SECONDARY_ATTRIBUTE_ID = 181;
    private const int INTELLIGENCE_ATTRIBUTE_ID = 165;
    private const int MEMORY_ATTRIBUTE_ID = 166;
    private const array MOON_ORE_TYPE_IDS = [45490, 45492, 45494];
    private const float MOON_ORE_UNIT_VOLUME = 10.0;
    private const int MOON_ORE_PORTION_SIZE = 100;
    private const int COMPRESSED_MOON_ORE_ID_OFFSET = 800_000_000;
    private const int LAUNCHPAD_TYPE_ID = 2256;
    private const int SPACEPORTS_GROUP_ID = 1030;
    private const float LAUNCHPAD_CAPACITY = 10000.0;
    private const float PLANETARY_COMMODITY_VOLUME = 0.38;
    private const int PLANETARY_CYCLE_SECONDS = 3600;
    private const int PLANETARY_INPUT_QUANTITY = 40;
    private const array PLANETARY_SCHEMATICS = [66 => [3645, 2390], 73 => [2398, 2399], 76 => [2400, 2401]];
    private const int ORE_PROCESSING_SKILL_ID = 999_911_301;
    private const int REPROCESSING_SKILL_ATTRIBUTE_ID = 790;
    private const int LEDGER_ORE_TYPE_ID = 1230;
    private const int OTHER_CORPORATION_ID = 98_999_911;
    private const int OTHER_CORPORATION_MOON_ID = 40_999_911;
    private const array OTHER_TYPE_IDS = [self::TRITANIUM, self::PYERITE, self::MEXALLON, 2048, 1230, 1228, 1224, 45490, 45492, 45494];

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = self::getContainer()->get(Connection::class);
        $this->seedSde();
        $this->seedJitaPrices();
    }

    public function testTheCommandIsRegisteredInTheDevEnvironmentOnly(): void
    {
        $environments = array_map(
            static fn (\ReflectionAttribute $attribute): string => $attribute->newInstance()->env,
            (new \ReflectionClass(DemoSeedCommand::class))->getAttributes(When::class),
        );

        self::assertSame(['dev'], $environments);
    }

    public function testSeedsOneFictitiousAccountWithThreeCharactersWhoseTokensNeverNeedARefresh(): void
    {
        $tester = $this->seed();

        $owner = $this->demoOwner();
        self::assertStringContainsString((string) $owner->getId(), $tester->getDisplay());
        self::assertStringContainsString('lexik:jwt:generate-token', $tester->getDisplay());
        self::assertStringContainsString("localStorage['jwt_token']", $tester->getDisplay());
        self::assertTrue($owner->isActive(1));
        self::assertCount(3, $owner->getCharacters());
        self::assertSame(DemoCast::CORPORATION_NAME, $owner->getCorporationName());
        foreach ($owner->getCharacters() as $character) {
            self::assertFalse($character->getEveToken()?->isExpiringSoon(365 * 86_400));
        }
    }

    public function testSeedsAnActiveACompletedAndAGroupProjectWithPurchasesJobsAndSales(): void
    {
        $this->seed();

        $projects = $this->em->getRepository(IndustryProject::class)->findBy(['owner' => $this->demoOwner()]);
        $statuses = array_map(static fn (IndustryProject $project): string => $project->getStatus()->value, $projects);
        sort($statuses);
        self::assertSame([ProjectStatus::Completed->value, ProjectStatus::InProgress->value, ProjectStatus::InProgress->value], $statuses);
        self::assertGreaterThan(0, $this->rows('industry_project_purchases'));
        self::assertGreaterThan(0, $this->rows('industry_project_job_matches'));
        self::assertSame(3, $this->rows('industry_project_sales'));
        self::assertSame(3, (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT c.member_id) FROM industry_project_contributions c JOIN industry_projects p ON p.id = c.project_id WHERE c.type = ? AND p.private = false',
            [ContributionType::Material->value],
        ));
    }

    public function testTheCompletedProjectShowsAKnownCostAndAKnownNetRevenue(): void
    {
        $this->seed();

        $completed = $this->em->getRepository(IndustryProject::class)->findOneBy(['lifecycle.status' => ProjectStatus::Completed]);
        $distribution = self::getContainer()->get(ProjectDistributionService::class)->calculateDistribution($completed ?? self::fail('No completed project.'));

        self::assertGreaterThan(0.0, $distribution->totalProjectCost);
        self::assertNotNull($distribution->netRevenue);
        self::assertNotNull($distribution->marginPercent);
    }

    #[Group('issue-2127')]
    public function testTheCompletedProjectSellsExactlyWhatItProduced(): void
    {
        $this->seed();

        $completed = $this->completedProject();
        $producedUnits = array_sum(array_map(
            static fn (IndustryProjectBomLine $line): int => $line->getRequiredQuantity(),
            array_filter($completed->getBomItems()->toArray(), static fn (IndustryProjectBomLine $line): bool => $line->isJob() && $line->getJobGroup() === 'final'),
        ));
        $soldUnits = array_sum(array_map(static fn (IndustryProjectSale $sale): int => $sale->getQuantity(), $completed->getSales()->toArray()));

        self::assertGreaterThan(0, $producedUnits);
        self::assertSame($producedUnits, $soldUnits);
    }

    #[Group('issue-2127')]
    public function testTheCompletedProjectShowsAPlausiblePositiveMargin(): void
    {
        $this->seed();

        $distribution = self::getContainer()->get(ProjectDistributionService::class)->calculateDistribution($this->completedProject());

        self::assertNotNull($distribution->marginPercent);
        self::assertGreaterThanOrEqual(10.0, $distribution->marginPercent);
        self::assertLessThanOrEqual(30.0, $distribution->marginPercent);
    }

    #[Group('issue-2127')]
    public function testTheCompletedProjectSurplusValuesItsMaterials(): void
    {
        $this->seed();

        $surplus = self::getContainer()->get(ProjectSurplusBuilder::class)->build($this->completedProject());
        $materialLines = array_filter($surplus->lines, static fn (ProjectSurplusLine $line): bool => $line->source === ProjectSurplusSource::Contribution);

        self::assertNotSame([], $materialLines);
        foreach ($materialLines as $line) {
            self::assertNotNull($line->surplusValue, $line->typeName);
        }
        self::assertGreaterThan(0.0, $surplus->totalValue);
    }

    #[Group('issue-2127')]
    public function testTheActiveProjectKeepsItsSaleAtTheJitaPrice(): void
    {
        $this->seed();

        $active = $this->em->getRepository(IndustryProject::class)->findOneBy(['identity.name' => 'Ishtar batch for the Meridian doctrine']) ?? self::fail('No active project.');
        $sales = $active->getSales()->toArray();

        self::assertCount(1, $sales);
        self::assertSame(self::ACTIVE_SOLD_UNITS_AT_FIXTURE_PRICES, $sales[0]->getQuantity());
        self::assertEqualsWithDelta(self::UNIT_PRICE * 1.04, $sales[0]->getUnitPrice(), 0.01);
    }

    #[Group('issue-2174')]
    public function testTheActiveProjectShowsAPositiveProvisionalProfitWhileKeepingUnitsToSell(): void
    {
        $this->seed();

        $distribution = self::getContainer()->get(ProjectDistributionService::class)->calculateDistribution($this->activeProject());

        self::assertNotNull($distribution->netRevenue);
        self::assertNotNull($distribution->totalProjectCost);
        self::assertGreaterThan($distribution->totalProjectCost, $distribution->netRevenue);
        self::assertNotSame([], $distribution->unsoldProducts);
    }

    #[Group('issue-2174')]
    public function testTheActiveProjectFlowFindsAContainerAtEveryStationAndStockOnSite(): void
    {
        $roles = $this->createStub(CharacterService::class);
        $roles->method('readCorporationRoles')->willReturn(['Director']);
        self::getContainer()->set(CharacterService::class, $roles);
        $this->seed();

        $entries = self::getContainer()->get(ProjectStationQuantities::class)->of($this->activeProject());

        $stockedStations = 0;
        foreach ($entries as $entry) {
            self::assertNotNull($entry->stations, $entry->typeName);
            foreach ($entry->stations as $station) {
                self::assertNull($station->unknownReason, sprintf('%s at %s', $entry->typeName, (string) $station->stationName));
                $stockedStations += ($station->onSite ?? 0) > 0 ? 1 : 0;
            }
        }
        self::assertGreaterThan(0, $stockedStations);
    }

    #[Group('issue-2174')]
    public function testTheActiveProjectContainersSurviveClearWithoutDuplicates(): void
    {
        $this->seed();
        $assetsAfterFirstSeed = $this->demoCorporationAssetCount();
        $this->seed(['--clear' => true]);

        self::assertGreaterThan(0, $assetsAfterFirstSeed);
        self::assertSame($assetsAfterFirstSeed, $this->demoCorporationAssetCount());
        self::assertGreaterThan(0, count($this->activeProject()->getContainers()));
    }

    #[Group('issue-2125')]
    public function testEveryStepOfTheDemoProjectsIsPlannedInAConfiguredStructure(): void
    {
        $this->seed();

        $steps = $this->em->getRepository(IndustryProjectBomLine::class)->findBy(['isJob' => true]);

        self::assertNotEmpty($steps);
        foreach ($steps as $step) {
            self::assertNotNull($step->getPlannedStructureId(), sprintf('Step of type %d (%s)', $step->getTypeId(), (string) $step->getActivityType()));
        }
    }

    #[Group('issue-2126')]
    public function testTheActiveProjectListsTwoSellOrdersOfItsUnsoldUnitsOneOfThemUndercut(): void
    {
        $this->seed();

        $owner = $this->demoOwner();
        $active = $this->em->getRepository(IndustryProject::class)->findOneBy(['owner' => $owner, 'usage.private' => true, 'lifecycle.status' => ProjectStatus::InProgress]) ?? self::fail('No active project.');
        $orders = self::getContainer()->get(ProjectSellOrdersReader::class)->of($active, $owner)->orders;

        self::assertCount(2, $orders);
        [$undercut, $first] = $orders;
        self::assertSame(OrderPositionState::Undercut, $undercut->state);
        self::assertNotNull($undercut->undercutSince);
        self::assertSame(3, $undercut->rank);
        self::assertSame(self::UNIT_PRICE, $undercut->bestPrice);
        self::assertSame(99.99, $undercut->suggestedPrice);
        self::assertSame(OrderPositionState::First, $first->state);
        self::assertSame(1, $first->rank);
        self::assertSame(3, $undercut->volumeRemain + $first->volumeRemain);
    }

    public function testSeedsMiningMarketPveAndNotificationData(): void
    {
        $this->seed();

        foreach (['mining_entries', 'mining_operations', 'mining_operation_recurrences', 'corporation_mining_extractions', 'moon_tax_statements', 'market_favorites', 'market_price_alerts', 'market_price_history', 'pve_income', 'pve_expenses', 'notifications'] as $table) {
            self::assertGreaterThan(0, $this->rows($table), $table);
        }
        self::assertSame(6, $this->rows('mining_operation_members'));
    }

    #[Group('issue-2170')]
    public function testEveryDemoMoonChunkShowsAKnownValue(): void
    {
        $this->seed();

        $extractions = $this->em->getRepository(CorporationMiningExtraction::class)->findBy(['corporationId' => DemoCast::CORPORATION_ID]);
        self::assertNotSame([], $extractions);
        $views = self::getContainer()->get(MoonChunkValueReader::class)->read($this->demoOwner(), $extractions, new \DateTimeImmutable());
        foreach ($extractions as $extraction) {
            self::assertSame(MoonChunkValuer::STATUS_KNOWN, $views[$extraction]['status'], $extraction->getMoonName() . ' ' . (string) $views[$extraction]['reason']);
            self::assertGreaterThan(0.0, $views[$extraction]['totalValue']);
        }
    }

    #[Group('issue-2170')]
    public function testDemoMoonCompositionsAreRecreatedByClearWithoutDuplicatesAndLeaveOtherCorporationsAlone(): void
    {
        $this->em->persist((new MoonComposition())
            ->setCorporationId(self::OTHER_CORPORATION_ID)
            ->setMoonId(self::OTHER_CORPORATION_MOON_ID)
            ->setRecordedAt(new \DateTimeImmutable())
            ->setLines([['typeId' => self::MOON_ORE_TYPE_IDS[0], 'share' => 0.5]]));
        $this->em->flush();

        $this->seed();
        $demoCompositions = $this->demoCompositionCount();
        self::assertGreaterThan(0, $demoCompositions);

        $this->seed(['--clear' => true]);

        self::assertSame($demoCompositions, $this->demoCompositionCount());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM moon_compositions WHERE corporation_id = ?', [self::OTHER_CORPORATION_ID]));
    }

    public function testSeedsPlanetaryColoniesForTheDemoCharactersOnly(): void
    {
        $realCharacter = $this->createCharacter(name: 'Real Pilot');
        $this->em->flush();

        $this->seed();

        self::assertSame(6, $this->rows('planetary_colonies'));
        self::assertSame([], $this->em->getRepository(PlanetaryColony::class)->findBy(['character' => $realCharacter->getId()]));
    }

    #[Group('issue-2171')]
    public function testTheDemoOwnerHasAPlanetaryHomeLocationAtTheAssemblyStructure(): void
    {
        $this->seed();

        $owner = $this->demoOwner();
        $assembly = $this->em->getRepository(IndustryStructureConfig::class)->findOneBy(['user' => $owner, 'isDefault' => true]) ?? self::fail('No demo structure config.');
        self::assertSame(DemoCast::ASSEMBLY_STRUCTURE_ID, $owner->getPlanetaryHomeLocationId());
        self::assertSame($assembly->getName(), $owner->getPlanetaryHomeLocationName());
    }

    #[Group('issue-2171')]
    public function testTheDemoHomeLocationSurvivesClearAndLeavesOtherUsersWithoutOne(): void
    {
        $realUser = (new User())->setPlanetaryHomeLocation(60003760, 'Jita IV - Moon 4 - Caldari Navy Assembly Plant');
        $this->em->persist($realUser);
        $this->em->flush();
        $realUserId = $realUser->getId();

        $this->seed();
        $this->seed(['--clear' => true]);

        self::assertSame(DemoCast::ASSEMBLY_STRUCTURE_ID, $this->demoOwner()->getPlanetaryHomeLocationId());
        self::assertSame(60003760, $this->em->getRepository(User::class)->find($realUserId)?->getPlanetaryHomeLocationId());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM users WHERE planetary_home_location_id = ?', [DemoCast::ASSEMBLY_STRUCTURE_ID]));
    }

    #[Group('issue-2172')]
    public function testEveryDemoColonyHasAPlanetName(): void
    {
        $this->seed();

        $colonies = $this->em->getRepository(PlanetaryColony::class)->findAll();
        self::assertCount(6, $colonies);
        foreach ($colonies as $colony) {
            self::assertNotNull($colony->getPlanetName(), sprintf('Planet %d has no name', $colony->getPlanetId()));
            self::assertNotSame('', $colony->getPlanetName());
        }
    }

    #[Group('issue-2172')]
    public function testAtLeastOneDemoLaunchpadFeedsAFactoryAndClearKeepsThatCount(): void
    {
        $this->seedPlanetarySde();

        $this->seed();
        $fedAfterFirstSeed = $this->fedLaunchpadCount();
        $this->seed(['--clear' => true]);

        self::assertGreaterThanOrEqual(1, $fedAfterFirstSeed);
        self::assertSame($fedAfterFirstSeed, $this->fedLaunchpadCount());
    }

    #[Group('issue-2172')]
    public function testEveryFeedOfADemoLaunchpadNamesItsPlanetAndAGoodWithAKnownDailyRate(): void
    {
        $this->seedPlanetarySde();
        $this->seed();

        $launchpads = $this->planetaryNeeds()['launchpads'];
        foreach ($launchpads as $launchpad) {
            self::assertNotNull($launchpad['planetName']);
            foreach ($launchpad['feeds'] as $feed) {
                self::assertGreaterThan(0.0, $feed['dailyRate']);
                self::assertNotNull($feed['typeName']);
            }
        }
    }

    public function testClearingTheColoniesOfSomeCharactersKeepsTheColoniesOfTheOthers(): void
    {
        $this->seed();
        $realCharacter = $this->createCharacter(name: 'Real Pilot');
        $this->em->flush();
        $this->planetary(['--character' => [(string) $realCharacter->getEveCharacterId()]]);
        $seededForBoth = $this->rows('planetary_colonies');

        $this->planetary(['--character' => [(string) $realCharacter->getEveCharacterId()], '--clear' => true]);

        self::assertGreaterThan(6, $seededForBoth);
        self::assertSame($seededForBoth, $this->rows('planetary_colonies'));
    }

    #[Group('issue-2173')]
    public function testTheDemoOwnerHasALastMiningSyncDateOfNow(): void
    {
        $this->seed();

        $settings = $this->em->getRepository(UserLedgerSettings::class)->findOneBy(['user' => $this->demoOwner()]) ?? self::fail('No demo ledger settings.');
        $syncedAt = $settings->getLastMiningSyncAt() ?? self::fail('The demo mining sync date is unknown.');
        self::assertLessThanOrEqual(new \DateTimeImmutable(), $syncedAt);
        self::assertGreaterThan(new \DateTimeImmutable('-1 hour'), $syncedAt);
    }

    #[Group('issue-2173')]
    public function testTheDemoOwnerHasAComputedReprocessingYieldOnOneOfItsCharacters(): void
    {
        $this->seed();

        $owner = $this->demoOwner();
        $profile = $this->em->getRepository(ReprocessingProfile::class)->findOneBy(['user' => $owner]) ?? self::fail('No demo reprocessing profile.');
        $yield = $profile->getReprocessYield() ?? self::fail('The demo reprocessing yield is unknown.');
        self::assertGreaterThan(0.0, $yield);
        self::assertLessThanOrEqual(1.0, $yield);
        self::assertNull($profile->getFailure());
        self::assertSame(self::ORE_PROCESSING_SKILL_ID, $profile->getOreProcessingSkillTypeId());
        self::assertSame((string) $owner->getId(), (string) $profile->getCharacter()->getUser()?->getId());
    }

    #[Group('issue-2173')]
    public function testOneDemoOperationIsInProgressAndTheWeeklyOneStaysPlanned(): void
    {
        $this->seed();

        $owner = $this->demoOwner();
        $operations = $this->em->getRepository(MiningOperation::class);
        $inProgress = $operations->findBy(['owner' => $owner, 'status' => MiningOperationStatus::InProgress]);
        self::assertCount(1, $inProgress);
        $startedAt = $inProgress[0]->getStartedAt() ?? self::fail('The operation in progress has no start date.');
        self::assertLessThanOrEqual(new \DateTimeImmutable(), $startedAt);
        $ownerMembership = array_values(array_filter($inProgress[0]->getMembers()->getValues(), static fn ($member): bool => (string) $member->getUser()->getId() === (string) $owner->getId()));
        self::assertCount(1, $ownerMembership);
        self::assertSame(MiningOperationMemberStatus::Accepted, $ownerMembership[0]->getStatus());
        self::assertCount(1, $operations->findBy(['owner' => $owner, 'status' => MiningOperationStatus::Planned]));
    }

    #[Group('issue-2173')]
    public function testTheMiningSetupIsRecreatedByClearWithoutDuplicatesAndLeavesOtherUsersAlone(): void
    {
        $realUser = new User();
        $this->em->persist($realUser);
        $this->em->persist((new UserLedgerSettings())->setUser($realUser)->setLastMiningSyncAt(new \DateTimeImmutable('-3 days')));
        $this->em->flush();
        $realUserId = (string) $realUser->getId();

        $this->seed();
        $this->seed(['--clear' => true]);

        $ownerId = (string) $this->demoOwner()->getId();
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user_ledger_settings WHERE user_id = ?', [$ownerId]));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user_reprocessing_profiles WHERE user_id = ?', [$ownerId]));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM mining_operations WHERE owner_id = ? AND status = ?', [$ownerId, MiningOperationStatus::InProgress->value]));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user_ledger_settings WHERE user_id = ?', [$realUserId]));
        self::assertSame(2, $this->rows('user_ledger_settings'));
    }

    #[Group('issue-2173')]
    public function testFailsNamingTheSdeImportWhenTheOreProcessingSkillOfTheLedgerOreIsMissingAndSeedsNothing(): void
    {
        $this->connection->executeStatement('DELETE FROM sde_dgm_type_attributes WHERE type_id = ? AND attribute_id = ?', [self::LEDGER_ORE_TYPE_ID, self::REPROCESSING_SKILL_ATTRIBUTE_ID]);

        $tester = $this->tester();
        $exitCode = $tester->execute([]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('make sde-import', $tester->getDisplay());
        self::assertSame(0, $this->rows('users'));
        self::assertSame(0, $this->rows('user_reprocessing_profiles'));
    }

    #[Group('issue-2176')]
    public function testTheBlueprintLibraryListsPersonalOriginalsAndCopiesIncludingTheDemoProjectBlueprints(): void
    {
        $this->seed();

        $library = self::getContainer()->get(BlueprintLibraryReader::class)->readFor($this->demoOwner());
        $kindByTypeId = [];
        foreach ($library->rows as $row) {
            $kindByTypeId[$row->typeId] = $row->kind;
        }

        self::assertGreaterThan(0, $library->countByKind['bpo']);
        self::assertGreaterThan(0, $library->countByKind['bpc']);
        self::assertSame(BlueprintLibraryReader::KIND_COPY, $kindByTypeId[self::BLUEPRINT_ID_OFFSET + DemoIndustry::T2_PRODUCT_TYPE_ID] ?? null);
        self::assertSame(BlueprintLibraryReader::KIND_ORIGINAL, $kindByTypeId[self::BLUEPRINT_ID_OFFSET + DemoIndustry::GROUP_PRODUCT_TYPE_ID] ?? null);
    }

    #[Group('issue-2176')]
    public function testEveryDemoBlueprintBelongsToADemoOwnerCharacterWithAUniqueItemId(): void
    {
        $this->seed();

        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM owned_blueprints');
        $ownedByDemoCharacters = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM owned_blueprints b JOIN characters c ON c.id = b.character_id WHERE c.eve_character_id IN (?)',
            [array_keys(DemoCast::OWNER_CHARACTERS)],
            [ArrayParameterType::INTEGER],
        );
        $distinctItems = (int) $this->connection->fetchOne('SELECT COUNT(DISTINCT item_id) FROM owned_blueprints');

        self::assertGreaterThan(0, $total);
        self::assertSame($total, $ownedByDemoCharacters);
        self::assertSame($total, $distinctItems);
    }

    #[Group('issue-2176')]
    public function testTheStockpileHasTargetsForTheActiveProjectProductWithProgress(): void
    {
        $this->seed();

        $owner = $this->demoOwner();
        $status = self::getContainer()->get(StockpileService::class)->getStockpileStatus($owner);
        $items = array_merge(...array_column($status['stages'], 'items'));
        $percents = array_map(static fn (array $item): float => $item['percent'], $items);

        self::assertGreaterThan(0, $status['targetCount']);
        self::assertSame(
            [DemoIndustry::T2_PRODUCT_TYPE_ID],
            array_values(array_unique(array_map(static fn (array $item): ?int => $item['sourceProductTypeId'], $items))),
        );
        self::assertGreaterThan(0.0, max($percents));
        self::assertLessThan(100.0, min($percents));
    }

    public function testRunningItTwiceSeedsNothingMoreAndKeepsTheSameAccount(): void
    {
        $this->seed();
        $ownerId = (string) $this->demoOwner()->getId();
        $counts = $this->rowCounts();

        $tester = $this->seed();

        self::assertSame($ownerId, (string) $this->demoOwner()->getId());
        self::assertStringContainsString($ownerId, $tester->getDisplay());
        self::assertSame($counts, $this->rowCounts());
    }

    public function testClearRecreatesTheDemoDataAndKeepsEveryOtherAccount(): void
    {
        $realCharacter = $this->createCharacter(name: 'Real Pilot');
        $this->em->flush();
        $realCharacterId = (string) $realCharacter->getId();
        $this->seed();
        $ownerId = (string) $this->demoOwner()->getId();
        $counts = $this->rowCounts();

        $this->seed(['--clear' => true]);

        self::assertNotSame($ownerId, (string) $this->demoOwner()->getId());
        self::assertSame($counts, $this->rowCounts());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM characters WHERE id = ?', [$realCharacterId]));
    }

    #[Group('issue-1912')]
    public function testSeedsTheAssemblyStructureAndTheAssetVisibilityAndClearRecreatesThemWithoutDuplicates(): void
    {
        $this->seed();
        $this->assertDemoStructureConfigAndAssetVisibility();

        $this->seed(['--clear' => true]);

        $this->assertDemoStructureConfigAndAssetVisibility();
    }

    public function testFailsNamingTheMissingPrerequisiteAndSeedsNothing(): void
    {
        $this->jitaCache()->clear();

        $tester = $this->tester();
        $exitCode = $tester->execute([]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('app:sync-jita-market', $tester->getDisplay());
        self::assertSame(0, $this->rows('users'));
        self::assertSame(0, $this->rows('industry_projects'));
    }

    #[Group('issue-2124')]
    public function testEveryOwnerCharacterKnowsTheInventionAndTradingSkillsAtAPlausibleLevel(): void
    {
        $this->seed();

        $repository = $this->em->getRepository(CachedCharacterSkill::class);
        foreach ($this->demoOwner()->getCharacters() as $character) {
            $levels = [];
            foreach ($repository->findBy(['character' => $character]) as $skill) {
                $levels[$skill->getSkillId()] = $skill->getLevel();
            }
            foreach (self::SKILLS_KNOWN_BY_EACH_OWNER_CHARACTER as $skillId) {
                self::assertArrayHasKey($skillId, $levels, sprintf('%s misses skill %d', $character->getName(), $skillId));
                self::assertGreaterThanOrEqual(3, $levels[$skillId]);
                self::assertLessThanOrEqual(5, $levels[$skillId]);
            }
        }
    }

    #[Group('issue-2219')]
    public function testEveryOwnerCharacterCarriesTheAllSkillsSynchronisationMarker(): void
    {
        $this->seed();

        foreach ($this->demoOwner()->getCharacters() as $character) {
            self::assertNotNull($character->getAllSkillsSyncedAt(), sprintf('%s has no all skills synchronisation marker', $character->getName()));
        }
    }

    #[Group('issue-2124')]
    public function testTheInventionSkillsOfTheActiveT2ProductAreKnownForTheMainCharacter(): void
    {
        $this->seed();

        $main = $this->demoOwner()->getMainCharacter() ?? self::fail('The demo owner has no main character.');
        $levels = self::getContainer()->get(InventorSkills::class)->levelsFor(DemoIndustry::T2_PRODUCT_TYPE_ID, $main);

        self::assertTrue($levels->isKnown());
        self::assertGreaterThan(0, $levels->encryption);
    }

    #[Group('issue-2124')]
    public function testTheSellingFeesAreKnownForTheDemoOwner(): void
    {
        $this->seed();

        $fees = self::getContainer()->get(SellerSalesFeesResolver::class)->forUser($this->demoOwner());

        self::assertNotNull($fees);
    }

    #[Group('issue-2124')]
    public function testTheParticipantsOfTheGroupProjectKeepNoCachedSkills(): void
    {
        $this->seed();

        $participantSkillRows = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM cached_character_skills s JOIN characters c ON c.id = s.character_id WHERE c.eve_character_id IN (?)',
            [array_keys(DemoCast::PARTICIPANT_CHARACTERS)],
            [ArrayParameterType::INTEGER],
        );

        self::assertSame(0, $participantSkillRows);
    }

    #[Group('issue-2124')]
    public function testFailsNamingTheSdeImportWhenTheInventionOfTheActiveT2ProductIsMissingAndSeedsNothing(): void
    {
        $this->connection->executeStatement('DELETE FROM sde_industry_activity_products WHERE activity_id = ?', [self::INVENTION_ACTIVITY_ID]);

        $tester = $this->tester();
        $exitCode = $tester->execute([]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('make sde-import', $tester->getDisplay());
        self::assertSame(0, $this->rows('users'));
        self::assertSame(0, $this->rows('cached_character_skills'));
    }

    #[Group('issue-2169')]
    public function testEveryDemoCharacterHasTheSlotsOfItsSkillsWithoutAStaleSkillsWarning(): void
    {
        $this->seed();

        $status = self::getContainer()->get(SlotTrackerService::class)->getSlotStatus($this->demoOwner());

        self::assertSame(0, $status['unknownSkillsCharacterCount']);
        self::assertFalse($status['skillsMayBeStale']);
        foreach ($status['characters'] as $character) {
            foreach (self::MAX_SLOTS_BY_CATEGORY as $category => $maxSlots) {
                self::assertSame($maxSlots, $character['slots'][$category]['max'], sprintf('%s: %s slots', $character['characterName'], $category));
            }
        }
    }

    #[Group('issue-2169')]
    public function testTheColonyMaximumOfEveryDemoCharacterIsKnownAndCoversItsColonies(): void
    {
        $this->seed();

        $skills = self::getContainer()->get(CachedCharacterSkillRepository::class);
        $inputs = [];
        foreach ($this->demoOwner()->getCharacters() as $character) {
            $inputs[] = [
                'characterId' => $character->getEveCharacterId(),
                'coloniesUsed' => \count($this->em->getRepository(PlanetaryColony::class)->findBy(['character' => $character])),
                'consolidationLevel' => $skills->findLevelsByEveCharacterId($character->getEveCharacterId())[CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION] ?? null,
            ];
        }
        $summary = self::getContainer()->get(PlanetarySlotCalculator::class)->calculate($inputs);

        foreach ($summary['characters'] as $row) {
            self::assertNotNull($row['maxColonies'], sprintf('Colony maximum unknown for character %d', $row['characterId']));
            self::assertGreaterThanOrEqual($row['coloniesUsed'], $row['maxColonies']);
        }
    }

    #[Group('issue-2169')]
    public function testEverySkillGainLineOfTheDemoCharactersKnowsItsTrainingTime(): void
    {
        $this->seed();

        $estimator = self::getContainer()->get(SkillGainEstimator::class);
        $owner = $this->demoOwner();
        $to = new \DateTimeImmutable();
        foreach ($owner->getCharacters() as $character) {
            $lines = $estimator->estimate($owner, $character, $to->modify('-30 days'), $to)->lines;

            self::assertNotEmpty($lines, sprintf('%s has no skill to train', $character->getName()));
            foreach ($lines as $line) {
                self::assertNull($line->trainingUnknownReason, sprintf('%s: skill %d training unknown (%s)', $character->getName(), $line->skillId, $line->trainingUnknownReason?->value));
                self::assertNotNull($line->trainingSeconds);
            }
        }
    }

    #[Group('issue-2169')]
    public function testTheSkillPointsOfEachDemoSkillFollowItsRankAndLevel(): void
    {
        $this->seed();

        $repository = $this->em->getRepository(CachedCharacterSkill::class);
        foreach ($this->demoOwner()->getCharacters() as $character) {
            $massProduction = $repository->findOneBy(['character' => $character, 'skillId' => CachedCharacterSkill::SKILL_MASS_PRODUCTION]) ?? self::fail('No Mass Production.');
            $advancedMassProduction = $repository->findOneBy(['character' => $character, 'skillId' => CachedCharacterSkill::SKILL_ADVANCED_MASS_PRODUCTION]) ?? self::fail('No Advanced Mass Production.');

            self::assertSame(self::MASS_PRODUCTION_LEVEL_5_RANK_3_POINTS, $massProduction->getSkillPoints());
            self::assertSame(self::ADVANCED_MASS_PRODUCTION_LEVEL_4_RANK_8_POINTS, $advancedMassProduction->getSkillPoints());
        }
    }

    #[Group('issue-2169')]
    public function testFailsNamingTheSdeImportWhenASkillRankIsMissingAndSeedsNothing(): void
    {
        $this->connection->executeStatement('DELETE FROM sde_dgm_type_attributes WHERE type_id = ?', [CachedCharacterSkill::SKILL_MASS_PRODUCTION]);

        $tester = $this->tester();
        $exitCode = $tester->execute([]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('make sde-import', $tester->getDisplay());
        self::assertSame(0, $this->rows('users'));
        self::assertSame(0, $this->rows('cached_character_attributes'));
    }

    private function assertDemoStructureConfigAndAssetVisibility(): void
    {
        $owner = $this->demoOwner();
        self::assertSame(2, $this->rows('industry_structure_configs'));
        $config = $this->em->getRepository(IndustryStructureConfig::class)->findOneBy(['user' => $owner, 'isDefault' => true]) ?? self::fail('No demo structure config.');
        self::assertSame('azbel', $config->getStructureType());
        self::assertTrue($config->isDefault());
        self::assertSame(DemoCast::CORPORATION_ID, (int) $config->getCorporationId());
        self::assertSame(DemoCast::ASSEMBLY_STRUCTURE_ID, (int) $config->getLocationId());

        self::assertSame(1, $this->rows('corp_asset_visibility'));
        $visibility = $this->em->getRepository(CorpAssetVisibility::class)->findOneBy(['corporationId' => DemoCast::CORPORATION_ID]) ?? self::fail('No demo asset visibility.');
        self::assertSame([1, 2, 3], $visibility->getVisibleDivisions());
        self::assertSame((string) $owner->getId(), (string) $visibility->getConfiguredBy()?->getId());
    }

    /**
     * @param array<string, mixed> $input
     */
    private function seed(array $input = []): CommandTester
    {
        $tester = $this->tester();
        $exitCode = $tester->execute($input);
        self::assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());
        $this->em->clear();

        return $tester;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function planetary(array $input): void
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:seed-planetary'));
        self::assertSame(Command::SUCCESS, $tester->execute($input));
        $this->em->clear();
    }

    private function seedPlanetarySde(): void
    {
        $group = (new InvGroup())->setGroupId(self::SPACEPORTS_GROUP_ID)->setGroupName('Spaceports')->setCategory($this->em->getRepository(InvCategory::class)->find(self::FIXTURE_CATEGORY_ID) ?? self::fail('No fixture category.'));
        $this->em->persist($group);
        $this->em->persist((new InvType())->setTypeId(self::LAUNCHPAD_TYPE_ID)->setTypeName('Launchpad')->setGroup($group)->setPublished(true)->setCapacity(self::LAUNCHPAD_CAPACITY));
        $this->em->flush();

        foreach (self::PLANETARY_SCHEMATICS as $schematicId => $inputTypeIds) {
            $this->connection->insert('sde_planet_schematics', ['schematic_id' => $schematicId, 'schematic_name' => 'Schematic ' . $schematicId, 'cycle_time' => self::PLANETARY_CYCLE_SECONDS]);
            foreach ($inputTypeIds as $inputTypeId) {
                $this->connection->insert('sde_planet_schematic_types', ['schematic_id' => $schematicId, 'type_id' => $inputTypeId, 'is_input' => 'true', 'quantity' => self::PLANETARY_INPUT_QUANTITY]);
                $this->em->persist((new InvType())->setTypeId($inputTypeId)->setTypeName('Commodity ' . $inputTypeId)->setGroup($group)->setPublished(true)->setVolume(self::PLANETARY_COMMODITY_VOLUME));
            }
            $this->connection->insert('sde_planet_schematic_types', ['schematic_id' => $schematicId, 'type_id' => 9_000_000 + $schematicId, 'is_input' => 'false', 'quantity' => 5]);
        }
        $this->em->flush();
    }

    /**
     * @return array{launchpads: list<array<string, mixed>>}
     */
    private function planetaryNeeds(): array
    {
        $colonies = $this->em->getRepository(PlanetaryColony::class)->findAll();

        return self::getContainer()->get(PlanetaryInputNeedsCalculator::class)->calculate($colonies);
    }

    private function fedLaunchpadCount(): int
    {
        return \count(array_filter($this->planetaryNeeds()['launchpads'], static fn (array $launchpad): bool => $launchpad['feeds'] !== []));
    }

    private function tester(): CommandTester
    {
        return new CommandTester((new Application(self::$kernel))->find('app:demo:seed'));
    }

    private function completedProject(): IndustryProject
    {
        return $this->em->getRepository(IndustryProject::class)->findOneBy(['lifecycle.status' => ProjectStatus::Completed]) ?? self::fail('No completed project.');
    }

    private function activeProject(): IndustryProject
    {
        return $this->em->getRepository(IndustryProject::class)->findOneBy(['owner' => $this->demoOwner(), 'usage.private' => true, 'lifecycle.status' => ProjectStatus::InProgress]) ?? self::fail('No active project.');
    }

    private function demoCorporationAssetCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM cached_assets WHERE corporation_id = ?', [DemoCast::CORPORATION_ID]);
    }

    private function demoOwner(): User
    {
        $character = $this->em->getRepository(\App\Entity\Character::class)->findOneBy(['eveCharacterId' => array_key_first(DemoCast::OWNER_CHARACTERS)]);

        return $character?->getUser() ?? self::fail('The demo account was not seeded.');
    }

    private function demoCompositionCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM moon_compositions WHERE corporation_id = ?', [DemoCast::CORPORATION_ID]);
    }

    private function rows(string $table): int
    {
        return (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s', $table));
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $tables = ['users', 'characters', 'eve_tokens', 'industry_projects', 'industry_project_purchases', 'industry_project_sales', 'cached_industry_jobs', 'mining_entries', 'mining_operations', 'corporation_mining_extractions', 'moon_tax_statements', 'planetary_colonies', 'cached_character_skills', 'cached_character_attributes', 'market_favorites', 'market_price_history', 'pve_income', 'notifications', 'cached_character_orders', 'industry_structure_configs', 'industry_user_settings', 'user_ledger_settings', 'user_reprocessing_profiles', 'owned_blueprints', 'industry_stockpile_targets'];

        return array_combine($tables, array_map($this->rows(...), $tables));
    }

    private function jitaCache(): CacheItemPoolInterface
    {
        return self::getContainer()->get('structure_market.cache');
    }

    private function compressedTypeId(int $rawTypeId): int
    {
        return self::COMPRESSED_MOON_ORE_ID_OFFSET + $rawTypeId;
    }

    private function seedJitaPrices(): void
    {
        $cache = $this->jitaCache();
        foreach (self::MOON_ORE_TYPE_IDS as $rawTypeId) {
            $cache->save($cache->getItem('jita_orders_buy_' . $this->compressedTypeId($rawTypeId))->set([['price' => self::UNIT_PRICE, 'volume' => 1_000_000_000]]));
        }
        foreach ([...$this->productTypeIds(), self::COMPONENT_TYPE_ID, ...self::OTHER_TYPE_IDS] as $typeId) {
            $price = \in_array($typeId, self::BILL_OF_MATERIALS_TYPE_IDS, true) ? self::BILL_OF_MATERIALS_PRICE : self::UNIT_PRICE;
            $cache->save($cache->getItem('jita_orders_sell_' . $typeId)->set([['price' => $price, 'volume' => 1_000_000_000]]));
        }
    }

    /**
     * @return list<int>
     */
    private function productTypeIds(): array
    {
        return array_values(array_unique([
            DemoIndustry::T2_PRODUCT_TYPE_ID,
            DemoIndustry::COMPLETED_PRODUCT_TYPE_ID,
            DemoIndustry::GROUP_PRODUCT_TYPE_ID,
            ...array_diff(DemoFinances::WATCHED_TYPE_IDS, self::OTHER_TYPE_IDS),
        ]));
    }

    private function seedSde(): void
    {
        $category = (new InvCategory())->setCategoryId(self::FIXTURE_CATEGORY_ID)->setCategoryName('Demo fixtures');
        $group = (new InvGroup())->setGroupId(self::FIXTURE_GROUP_ID)->setGroupName('Demo fixtures')->setCategory($category);
        $this->em->persist($category);
        $this->em->persist($group);
        $typeIds = [...$this->productTypeIds(), self::COMPONENT_TYPE_ID, self::T1_BLUEPRINT_ID, self::BLUEPRINT_ID_OFFSET + DemoIndustry::T2_PRODUCT_TYPE_ID, ...self::OTHER_TYPE_IDS];
        foreach ($typeIds as $typeId) {
            $this->em->persist((new InvType())->setTypeId($typeId)->setTypeName('Type ' . $typeId)->setGroup($group)->setPublished(true)->setVolume(\in_array($typeId, self::MOON_ORE_TYPE_IDS, true) ? self::MOON_ORE_UNIT_VOLUME : null)->setPortionSize(\in_array($typeId, self::MOON_ORE_TYPE_IDS, true) ? self::MOON_ORE_PORTION_SIZE : null));
        }
        foreach (self::MOON_ORE_TYPE_IDS as $rawTypeId) {
            $this->em->persist((new InvType())->setTypeId($this->compressedTypeId($rawTypeId))->setTypeName('Compressed Type ' . $rawTypeId)->setGroup($group)->setPublished(true)->setPortionSize(1));
        }
        $scienceGroup = (new InvGroup())->setGroupId(self::SCIENCE_GROUP_ID)->setGroupName('Science')->setCategory($category);
        $this->em->persist($scienceGroup);
        foreach ([self::FIRST_SCIENCE_SKILL, self::SECOND_SCIENCE_SKILL] as $skillId) {
            $this->em->persist((new InvType())->setTypeId($skillId)->setTypeName('Skill ' . $skillId)->setGroup($scienceGroup)->setPublished(true));
        }
        $this->em->flush();

        foreach ([DemoIndustry::T2_PRODUCT_TYPE_ID, DemoIndustry::COMPLETED_PRODUCT_TYPE_ID, DemoIndustry::GROUP_PRODUCT_TYPE_ID] as $typeId) {
            $this->seedBlueprint($typeId, [self::TRITANIUM => 400, self::MEXALLON => 40, self::COMPONENT_TYPE_ID => 4]);
        }
        $this->seedBlueprint(self::COMPONENT_TYPE_ID, [self::PYERITE => 50]);
        $this->seedInvention();
        $this->seedSkillAttributes();
        $this->connection->insert('sde_dgm_type_attributes', ['type_id' => self::LEDGER_ORE_TYPE_ID, 'attribute_id' => self::REPROCESSING_SKILL_ATTRIBUTE_ID, 'value_int' => self::ORE_PROCESSING_SKILL_ID]);
    }

    private function seedSkillAttributes(): void
    {
        $skillIds = [...self::SDE_SKILLS, self::FIRST_SCIENCE_SKILL, self::SECOND_SCIENCE_SKILL, self::ENCRYPTION_SKILL];
        foreach ($skillIds as $skillId) {
            foreach ([self::RANK_ATTRIBUTE_ID => self::RANK_BY_SKILL_ID[$skillId] ?? self::SKILL_RANK, self::PRIMARY_ATTRIBUTE_ID => self::INTELLIGENCE_ATTRIBUTE_ID, self::SECONDARY_ATTRIBUTE_ID => self::MEMORY_ATTRIBUTE_ID] as $attributeId => $value) {
                $this->connection->insert('sde_dgm_type_attributes', ['type_id' => $skillId, 'attribute_id' => $attributeId, 'value_float' => $value]);
            }
        }
    }

    private function seedInvention(): void
    {
        $t2BlueprintId = self::BLUEPRINT_ID_OFFSET + DemoIndustry::T2_PRODUCT_TYPE_ID;
        $this->connection->insert('sde_industry_activity_products', ['type_id' => self::T1_BLUEPRINT_ID, 'activity_id' => self::INVENTION_ACTIVITY_ID, 'product_type_id' => $t2BlueprintId, 'quantity' => 1, 'probability' => self::BASE_INVENTION_PROBABILITY]);
        foreach ([self::FIRST_SCIENCE_SKILL, self::SECOND_SCIENCE_SKILL, self::ENCRYPTION_SKILL] as $skillId) {
            $this->connection->insert('sde_industry_activity_skills', ['type_id' => self::T1_BLUEPRINT_ID, 'activity_id' => self::INVENTION_ACTIVITY_ID, 'skill_id' => $skillId, 'level' => 1]);
        }
    }

    /**
     * @param array<int, int> $materials
     */
    private function seedBlueprint(int $productTypeId, array $materials): void
    {
        $blueprintId = self::BLUEPRINT_ID_OFFSET + $productTypeId;
        $this->connection->insert('sde_industry_blueprints', ['type_id' => $blueprintId, 'max_production_limit' => 200]);
        $this->connection->insert('sde_industry_activities', ['type_id' => $blueprintId, 'activity_id' => 1, 'time' => 900]);
        $this->connection->insert('sde_industry_activity_products', ['type_id' => $blueprintId, 'activity_id' => 1, 'product_type_id' => $productTypeId, 'quantity' => 1]);
        foreach ($materials as $materialTypeId => $quantity) {
            $this->connection->insert('sde_industry_activity_materials', ['type_id' => $blueprintId, 'activity_id' => 1, 'material_type_id' => $materialTypeId, 'quantity' => $quantity]);
        }
    }
}
