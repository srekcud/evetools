<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Opportunities;

use App\Constant\EveConstants;
use App\Entity\CachedCharacterOrder;
use App\Entity\CachedCharacterSkill;
use App\Entity\IndustryUserSettings;
use App\Entity\Character;
use App\Entity\Sde\IndustryActivity;
use App\Entity\User;
use App\Industry\Application\CourierHub;
use App\Repository\CachedCharacterOrderRepository;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\IndustryProjectRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\IndustryActivityRepository;
use App\Repository\Sde\IndustryActivitySkillRepository;
use App\Service\Industry\BatchProfitScannerService;
use App\Service\Industry\Opportunities\FreeSlots;
use App\Service\Industry\Opportunities\OpportunityMarket;
use App\Service\Industry\Opportunities\OpportunitySort;
use App\Service\Industry\Opportunities\OwnMarketPresenceReader;
use App\Service\Industry\Opportunities\ProductionOpportunities;
use App\Service\Industry\Opportunities\ProductionOpportunityRanker;
use App\Service\Industry\Project\ProjectSellStructures;
use App\Service\Industry\Project\UnsoldProductsOfProject;
use App\Service\Industry\SellOrders\ProjectSellOrdersReader;
use App\Service\Industry\SalesFees\SalesFees;
use App\Service\Industry\SalesFees\SellerSalesFeesResolver;
use App\Service\Industry\SellQuoteReading;
use App\Service\Industry\RunningJobsReader;
use App\Service\TypeNameResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductionOpportunities::class)]
#[Group('issue-356')]
final class ProductionOpportunitiesTest extends TestCase
{
    private const int HAMMERHEAD_TYPE_ID = 2_446;
    private const int HAMMERHEAD_BLUEPRINT_ID = 2_447;
    private const int HIGH_ENERGY_PHYSICS_SKILL_ID = 11_433;
    private const int INDUSTRY_SKILL_ID = 3_380;
    private const int CAPITAL_HUB_ID = 1_035_466_617_946;
    private const int MANUFACTURING_ACTIVITY_ID = 1;

    /** @var list<array{venue: string, structureId: ?int, fees: ?SalesFees, courierHub: CourierHub, sellQuoteReading: SellQuoteReading}> */
    private array $scans = [];

    /** @var array<string, array<string, mixed>> */
    private array $slotStatusCharacters = [];

    /** @var array<string, array<int, int>> */
    private array $skillLevelsByCharacter = [];

    /** @var array<string, list<array{typeId: int, locationId: int, volumeRemain: int}>> */
    private array $sellOrdersByCharacter = [];

    /** @var list<string> */
    private array $charactersToReconnect = [];

    private ?SalesFees $salesFees = null;

    private ?IndustryUserSettings $industrySettings = null;

    protected function setUp(): void
    {
        $this->salesFees = new SalesFees(0.01, 0.036);
    }

    public function testJitaAndThePreferredStructureAreScannedAndEveryRowKeepsItsMarket(): void
    {
        $user = $this->pilot(preferredStructureId: self::CAPITAL_HUB_ID, preferredStructureName: 'Capital Hub');

        $result = $this->opportunities()->for($user, OpportunityMarket::All, OpportunitySort::WeeklyProfit, null);

        self::assertSame([['venue' => 'jita', 'structureId' => null], ['venue' => 'structure', 'structureId' => self::CAPITAL_HUB_ID]], array_map(
            static fn (array $scan): array => ['venue' => $scan['venue'], 'structureId' => $scan['structureId']],
            $this->scans,
        ));
        self::assertSame('Capital Hub', $result->capitalStructureName);
        self::assertEqualsCanonicalizing(['jita', 'capital'], array_map(static fn ($row): string => $row->market, $result->rows));
    }

    public function testEveryMarketIsScannedOnCachedSellQuotesOnlySoTheRankingNeverWaitsOnEsi(): void
    {
        $user = $this->pilot(preferredStructureId: self::CAPITAL_HUB_ID, preferredStructureName: 'Capital Hub');

        $this->opportunities()->for($user, OpportunityMarket::All, OpportunitySort::WeeklyProfit, null);

        self::assertSame([SellQuoteReading::CachedOnly, SellQuoteReading::CachedOnly], array_column($this->scans, 'sellQuoteReading'));
    }

    public function testWithoutAPreferredStructureOnlyJitaIsScannedAndTheCapitalIsAbsent(): void
    {
        $result = $this->opportunities()->for($this->pilot(), OpportunityMarket::All, OpportunitySort::WeeklyProfit, null);

        self::assertSame(['jita'], array_column($this->scans, 'venue'));
        self::assertNull($result->capitalStructureName);
        self::assertSame(['jita'], array_map(static fn ($row): string => $row->market, $result->rows));
    }

    public function testTheCapitalMarketScansOnlyThePreferredStructure(): void
    {
        $user = $this->pilot(preferredStructureId: self::CAPITAL_HUB_ID, preferredStructureName: 'Capital Hub');

        $result = $this->opportunities()->for($user, OpportunityMarket::Capital, OpportunitySort::WeeklyProfit, null);

        self::assertSame(['structure'], array_column($this->scans, 'venue'));
        self::assertSame(['capital'], array_map(static fn ($row): string => $row->market, $result->rows));
    }

    public function testTheSellerSalesFeesOfTheUserArePassedToTheScannerAndReportedAsKnownOrNot(): void
    {
        $known = $this->opportunities()->for($this->pilot(), OpportunityMarket::Jita, OpportunitySort::WeeklyProfit, null);
        $this->salesFees = null;
        $unknown = $this->opportunities()->for($this->pilot(), OpportunityMarket::Jita, OpportunitySort::WeeklyProfit, null);

        self::assertEquals(new SalesFees(0.01, 0.036), $this->scans[0]['fees']);
        self::assertNull($this->scans[1]['fees']);
        self::assertTrue($known->salesFeesKnown);
        self::assertFalse($unknown->salesFeesKnown);
    }

    #[Group('issue-1286')]
    public function testEveryScanReceivesTheCourierHubBuiltFromTheIndustrySettingsOfTheUser(): void
    {
        $this->industrySettings = (new IndustryUserSettings())
            ->setExportCostPerM3(900.0)
            ->setCourierHubSolarSystemId(30_002_187)
            ->setJumpBridgeCostPerM3(35.0);

        $this->opportunities()->for($this->pilot(preferredStructureId: self::CAPITAL_HUB_ID, preferredStructureName: 'Capital Hub'), OpportunityMarket::All, OpportunitySort::WeeklyProfit, null);

        self::assertEquals(
            [new CourierHub(30_002_187, 900.0, 35.0), new CourierHub(30_002_187, 900.0, 35.0)],
            array_column($this->scans, 'courierHub'),
        );
    }

    #[Group('issue-1286')]
    public function testWithoutIndustrySettingsTheScanReceivesTheDefaultCourierHub(): void
    {
        $this->opportunities()->for($this->pilot(), OpportunityMarket::Jita, OpportunitySort::WeeklyProfit, null);

        self::assertEquals([new CourierHub(30_000_772, 800.0, 0.0)], array_column($this->scans, 'courierHub'));
    }

    public function testFreeSlotsAreTheUnusedSlotsOfTheCharactersWithKnownSkillsNeverBelowZeroPerCharacter(): void
    {
        $this->slotStatusCharacters = [
            'Vessa' => $this->slotStatus(manufacturing: [5, 3], reaction: [0, 1], skillsUnknown: false),
            'Orrin' => $this->slotStatus(manufacturing: [1, 4], reaction: [1, 1], skillsUnknown: false),
            'Kaelen' => $this->slotStatus(manufacturing: [0, null], reaction: [0, null], skillsUnknown: true),
        ];
        $this->skillLevelsByCharacter = ['Vessa' => [], 'Orrin' => []];

        $result = $this->opportunities()->for($this->pilot(['Vessa', 'Orrin', 'Kaelen']), OpportunityMarket::Jita, OpportunitySort::WeeklyProfit, null);

        self::assertEquals(new FreeSlots(3, 1), $result->freeSlots);
    }

    public function testFreeSlotsAreUnknownWhenNoCharacterHasKnownSkills(): void
    {
        $this->slotStatusCharacters = ['Kaelen' => $this->slotStatus(manufacturing: [0, null], reaction: [0, null], skillsUnknown: true)];
        $this->skillLevelsByCharacter = [];

        $result = $this->opportunities()->for($this->pilot(['Kaelen']), OpportunityMarket::Jita, OpportunitySort::WeeklyProfit, null);

        self::assertNull($result->freeSlots);
        self::assertNull($result->rows[0]->weeklyQuantity);
    }

    public function testTheRequiredSkillsOfTheBlueprintAreComparedWithTheSkillsOfEachCharacterAndNamed(): void
    {
        $this->slotStatusCharacters = ['Vessa' => $this->slotStatus(manufacturing: [0, 5], reaction: [0, 1], skillsUnknown: false)];
        $this->skillLevelsByCharacter = ['Vessa' => [self::INDUSTRY_SKILL_ID => 5, self::HIGH_ENERGY_PHYSICS_SKILL_ID => 2]];

        $result = $this->opportunities()->for($this->pilot(['Vessa']), OpportunityMarket::Jita, OpportunitySort::WeeklyProfit, null);

        $row = $result->rows[0];
        self::assertCount(1, $row->missingSkills);
        self::assertSame(self::HIGH_ENERGY_PHYSICS_SKILL_ID, $row->missingSkills[0]->skillId);
        self::assertSame('High Energy Physics', $row->missingSkills[0]->name);
        self::assertSame(4, $row->missingSkills[0]->level);
    }

    public function testTheCapitalCapIsReportedAndLimitsTheQuantity(): void
    {
        $this->slotStatusCharacters = ['Vessa' => $this->slotStatus(manufacturing: [0, 5], reaction: [0, 1], skillsUnknown: false)];
        $this->skillLevelsByCharacter = ['Vessa' => [self::INDUSTRY_SKILL_ID => 5, self::HIGH_ENERGY_PHYSICS_SKILL_ID => 4]];

        $result = $this->opportunities()->for($this->pilot(['Vessa']), OpportunityMarket::Jita, OpportunitySort::WeeklyProfit, 1_400_000);

        self::assertSame(1_400_000, $result->capitalCap);
        self::assertSame(2, $result->rows[0]->weeklyQuantity);
    }

    #[Group('issue-2215')]
    public function testMyOpenSellOrdersOnTheRankedMarketAreDeductedFromTheWeeklyQuantity(): void
    {
        $this->slotStatusCharacters = ['Vessa' => $this->slotStatus(manufacturing: [0, 200], reaction: [0, 1], skillsUnknown: false)];
        $this->skillLevelsByCharacter = ['Vessa' => [self::INDUSTRY_SKILL_ID => 5, self::HIGH_ENERGY_PHYSICS_SKILL_ID => 4]];
        $this->sellOrdersByCharacter = ['Vessa' => [
            ['typeId' => self::HAMMERHEAD_TYPE_ID, 'locationId' => self::CAPITAL_HUB_ID, 'volumeRemain' => 100],
            ['typeId' => self::HAMMERHEAD_TYPE_ID, 'locationId' => EveConstants::JITA_STATION_ID, 'volumeRemain' => 10],
        ]];

        $result = $this->opportunities()->for($this->pilot(['Vessa'], self::CAPITAL_HUB_ID, 'Capital Hub'), OpportunityMarket::All, OpportunitySort::WeeklyProfit, null);

        $byMarket = [];
        foreach ($result->rows as $row) {
            $byMarket[$row->market] = $row;
        }
        self::assertSame(26, $byMarket['capital']->weeklyQuantity);
        self::assertSame(100, $byMarket['capital']->ownOnSale);
        self::assertSame(116, $byMarket['jita']->weeklyQuantity);
        self::assertSame(10, $byMarket['jita']->ownOnSale);
    }

    #[Group('issue-2215')]
    public function testTheCharactersWhoseOrdersCannotBeReadAreReported(): void
    {
        $this->charactersToReconnect = ['Vessa'];

        $result = $this->opportunities()->for($this->pilot(['Vessa']), OpportunityMarket::Jita, OpportunitySort::WeeklyProfit, null);

        self::assertSame(['Vessa'], $result->charactersToReconnect);
    }

    /**
     * @param list<string> $characterNames
     */
    private function pilot(array $characterNames = [], ?int $preferredStructureId = null, ?string $preferredStructureName = null): User
    {
        $user = new User();
        foreach ($characterNames as $name) {
            $user->addCharacter((new Character())->setName($name));
        }
        $user->setPreferredMarketStructureId($preferredStructureId);
        $user->setPreferredMarketStructureName($preferredStructureName);

        return $user;
    }

    /**
     * @param array{int, ?int} $manufacturing used and maximum
     * @param array{int, ?int} $reaction used and maximum
     *
     * @return array<string, mixed>
     */
    private function slotStatus(array $manufacturing, array $reaction, bool $skillsUnknown): array
    {
        return [
            'skillsUnknown' => $skillsUnknown,
            'slots' => [
                'manufacturing' => ['used' => $manufacturing[0], 'max' => $manufacturing[1]],
                'reaction' => ['used' => $reaction[0], 'max' => $reaction[1]],
                'science' => ['used' => 0, 'max' => $skillsUnknown ? null : 1],
            ],
        ];
    }

    private function opportunities(): ProductionOpportunities
    {
        $scanner = $this->createStub(BatchProfitScannerService::class);
        $scanner->method('scan')->willReturnCallback(function (?string $category, ?float $minMargin, ?float $minVolume, string $venue, ?int $structureId, int $solarSystemId, ?SalesFees $fees, CourierHub $courierHub, ?User $user, int $reactionSolarSystemId, SellQuoteReading $sellQuoteReading = SellQuoteReading::WithEsiFallback): array {
            $this->scans[] = ['venue' => $venue, 'structureId' => $structureId, 'fees' => $fees, 'courierHub' => $courierHub, 'sellQuoteReading' => $sellQuoteReading];

            return [$this->scanRow()];
        });

        $salesFeesResolver = $this->createStub(SellerSalesFeesResolver::class);
        $salesFeesResolver->method('forUser')->willReturnCallback(fn (): ?SalesFees => $this->salesFees);

        $runningJobs = $this->createStub(RunningJobsReader::class);
        $runningJobs->method('characterSlots')->willReturnCallback(fn (): array => array_values($this->slotStatusCharacters));

        $skillRequirements = $this->createStub(IndustryActivitySkillRepository::class);
        $skillRequirements->method('findSkillsForBlueprints')->willReturnCallback(
            fn (array $blueprintTypeIds, int $activityId): array => self::MANUFACTURING_ACTIVITY_ID === $activityId
                ? [self::HAMMERHEAD_BLUEPRINT_ID => [
                    ['skillId' => self::INDUSTRY_SKILL_ID, 'level' => 1],
                    ['skillId' => self::HIGH_ENERGY_PHYSICS_SKILL_ID, 'level' => 4],
                ]]
                : [],
        );

        $activities = $this->createStub(IndustryActivityRepository::class);
        $activities->method('findByTypeIdsAndActivityIds')->willReturn([
            self::HAMMERHEAD_BLUEPRINT_ID.'-'.self::MANUFACTURING_ACTIVITY_ID => (new IndustryActivity())
                ->setTypeId(self::HAMMERHEAD_BLUEPRINT_ID)
                ->setActivityId(self::MANUFACTURING_ACTIVITY_ID)
                ->setTime(302_400),
        ]);

        $characterSkills = $this->createStub(CachedCharacterSkillRepository::class);
        $characterSkills->method('hasCachedSkills')->willReturnCallback(
            fn (Character $character): bool => \array_key_exists((string) $character->getName(), $this->skillLevelsByCharacter),
        );
        $characterSkills->method('findAllSkillsForCharacter')->willReturnCallback(function (Character $character): array {
            $skills = [];
            foreach ($this->skillLevelsByCharacter[(string) $character->getName()] ?? [] as $skillId => $level) {
                $skills[$skillId] = (new CachedCharacterSkill())->setSkillId($skillId)->setLevel($level);
            }

            return $skills;
        });

        $typeNames = $this->createStub(TypeNameResolver::class);
        $typeNames->method('findNames')->willReturn([
            self::HIGH_ENERGY_PHYSICS_SKILL_ID => 'High Energy Physics',
            self::INDUSTRY_SKILL_ID => 'Industry',
        ]);

        $settingsRepository = $this->createStub(IndustryUserSettingsRepository::class);
        $settingsRepository->method('findOneBy')->willReturnCallback(fn (): ?IndustryUserSettings => $this->industrySettings);

        return new ProductionOpportunities(
            $scanner,
            new ProjectSellStructures(),
            $salesFeesResolver,
            $settingsRepository,
            $runningJobs,
            $skillRequirements,
            $activities,
            $characterSkills,
            $typeNames,
            new ProductionOpportunityRanker(),
            $this->presenceReader(),
        );
    }

    private function presenceReader(): OwnMarketPresenceReader
    {
        $orderRepository = $this->createStub(CachedCharacterOrderRepository::class);
        $orderRepository->method('findByCharacter')->willReturnCallback(fn (Character $character): array => array_map(
            static fn (array $order): CachedCharacterOrder => (new CachedCharacterOrder())
                ->setCharacter($character)
                ->setOrderId(random_int(1, 1_000_000_000))
                ->setTypeId($order['typeId'])
                ->setLocationId($order['locationId'])
                ->setPrice(1_000.0)
                ->setVolumeRemain($order['volumeRemain'])
                ->setVolumeTotal($order['volumeRemain'])
                ->setIssuedAt(new \DateTimeImmutable('2027-01-01 08:00:00'))
                ->setSyncedAt(new \DateTimeImmutable('2027-01-01 12:00:00')),
            $this->sellOrdersByCharacter[(string) $character->getName()] ?? [],
        ));

        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('findOpenOwnedBy')->willReturn([]);
        $projectRepository->method('findOpenOfAcceptedParticipant')->willReturn([]);

        $ordersReader = $this->createStub(ProjectSellOrdersReader::class);
        $ordersReader->method('charactersToReconnect')->willReturnCallback(fn (): array => $this->charactersToReconnect);

        return new OwnMarketPresenceReader($orderRepository, $projectRepository, new UnsoldProductsOfProject(), $ordersReader);
    }

    /**
     * @return array<string, mixed>
     */
    private function scanRow(): array
    {
        return [
            'typeId' => self::HAMMERHEAD_TYPE_ID,
            'typeName' => 'Hammerhead II',
            'groupName' => 'Medium Drone',
            'categoryLabel' => 'T2',
            'marginPercent' => 9.71,
            'profitPerUnit' => 64_088.53,
            'dailyVolume' => 180.0,
            'iskPerDay' => 0.0,
            'materialCost' => 600_000.0,
            'importCost' => 0.0,
            'exportCost' => 0.0,
            'sellPrice' => 760_000.0,
            'unitCost' => 659_773.47,
            'blueprintTypeId' => self::HAMMERHEAD_BLUEPRINT_ID,
            'outputPerRun' => 1,
            'teUsed' => 0,
            'meUsed' => 2,
            'activityType' => 'manufacturing',
            'unknownReason' => null,
        ];
    }
}
