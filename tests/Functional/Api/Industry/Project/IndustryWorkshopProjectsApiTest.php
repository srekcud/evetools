<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\CachedCharacterSkill;
use App\Entity\IndustryProject;
use App\Entity\IndustryUserSettings;
use App\Entity\IndustryProjectParticipant;
use App\Entity\IndustryProjectProduct;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Repository\TypePackagedVolumeRepository;
use App\Tests\Functional\Api\Industry\SeedsJitaOrderBooksAndCostIndices;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-335')]
#[Group('issue-569')]
final class IndustryWorkshopProjectsApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use SeedsJitaOrderBooksAndCostIndices;

    private const string WORKSHOP_URI = '/api/industry/workshop-projects';
    private const int REVENUE_UNIT_PRICE = 10_000_000;
    private const int SOLO_FINAL_QUANTITY = 4;
    private const float SOLO_APPROVED_COST = 12_540_000.0;
    private const float SOLO_FINAL_PROFIT = 24_460_000.0;
    private const float OWNER_PROVISIONAL_PROFIT_PART = 1_998_000.0;
    private const float MEMBER_PROVISIONAL_PROFIT_PART = 222_000.0;
    private const int ISHTAR_UNITS_TO_SELL = 4;
    private const float PROFIT_TOLERANCE = 0.01;
    private const int HUB_SOLAR_SYSTEM_ID = 30_000_772;
    private const float HECATE_PACKAGED_VOLUME = 5_000.0;
    private const float EXPORT_COST_PER_M3 = 10.0;
    private const float HECATE_JITA_TRANSPORT_COST = 50_000.0;
    private const float HECATE_JITA_PRICE = 900_000.0;
    private const float HECATE_JITA_NET_REVENUE = 856_125.0;
    private const float NOCXIUM_REMAINING_COST = 6_000.0;
    private const float NOCXIUM_ENGAGED_COST = 4_000.0;
    private const float OWNER_ISHTAR_APPROVED_COST = 499_500.0;
    private const float MEMBER_ISHTAR_APPROVED_COST = 55_500.0;

    private User $pilotWithoutMainCharacter;
    private User $latePilot;
    private IndustryProject $outsiderBatch;
    private IndustryProject $soloAwaitingBatch;
    private IndustryProject $soloSoldBatch;
    private IndustryProjectParticipant $soloAwaitingMembership;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->recordEsiRequestsInsteadOfSendingThem();
        $this->seedNoJitaSellOrderFor(self::HECATE_TYPE_ID);
        $this->ishtarBatch->addProduct((new IndustryProjectProduct())->setTypeId(self::ISHTAR_TYPE_ID)->setTypeName('Ishtar')->setRuns(self::ISHTAR_RUNS));

        $this->outsiderBatch = (new IndustryProject($this->outsider))->rename('Outsider batch')->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->em->persist($this->outsiderBatch);
        $this->addMembership($this->outsiderBatch, $this->outsider, ParticipantRole::Owner, ParticipantStatus::Accepted);

        $this->soloAwaitingBatch = $this->persistProject('Solo awaiting batch');
        $this->soloAwaitingMembership = $this->addMembership($this->soloAwaitingBatch, $this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
        $this->addJobLine($this->soloAwaitingBatch, self::HECATE_TYPE_ID, 'Hecate', 'final', 1, 1, 10, 20, null);

        $this->soloSoldBatch = $this->persistProject('Solo sold batch');
        $this->soloSoldBatch->changeSaleSettings($this->soloSoldBatch->getSaleSettings()->withFees(3.0, 4.5));
        $soloMembership = $this->addMembership($this->soloSoldBatch, $this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
        $soloMaterialLine = $this->addMaterialLine($this->soloSoldBatch, self::NOCXIUM_TYPE_ID, 'Nocxium', 2_000, 6_270.0);
        $this->addJobLine($this->soloSoldBatch, self::HECATE_TYPE_ID, 'Hecate', 'final', 1, self::SOLO_FINAL_QUANTITY, 10, 20, null);
        $this->addContribution($soloMembership, $soloMaterialLine, ContributionType::Material, 2_000, self::SOLO_APPROVED_COST, ContributionStatus::Approved);
        $this->addSale($this->soloSoldBatch, self::HECATE_TYPE_ID, 'Hecate', self::SOLO_FINAL_QUANTITY, self::REVENUE_UNIT_PRICE, 'Jita IV - Moon 4', '2026-11-02T10:00:00+00:00');

        $this->em->flush();
    }

    public function testListIsRefusedWithoutConnectedUser(): void
    {
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(401);
    }

    public function testOwnerReadsOnlyTheProjectsHeIsAnAcceptedMemberOf(): void
    {
        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            $this->sortedIds([$this->ishtarBatch, $this->hecateBatch, $this->soloAwaitingBatch, $this->soloSoldBatch]),
            $this->sortedResponseProjectIds(),
        );
    }

    public function testAcceptedMemberReadsOnlyTheProjectHeBelongsTo(): void
    {
        $this->client->loginUser($this->member, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame($this->sortedIds([$this->ishtarBatch]), $this->sortedResponseProjectIds());
    }

    public function testPendingParticipantReadsAnEmptyList(): void
    {
        $this->client->loginUser($this->pendingMember, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertSame([200, []], [$this->client->getResponse()->getStatusCode(), $this->responseJson()]);
    }

    public function testOutsiderReadsOnlyHisOwnProject(): void
    {
        $this->client->loginUser($this->outsider, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame($this->sortedIds([$this->outsiderBatch]), $this->sortedResponseProjectIds());
    }

    public function testMembersAreTheAcceptedParticipantsOrderedByRoleThenJoinedAt(): void
    {
        $this->enrollTeamOnIshtarBatch();

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            [
                ['characterId' => $this->owner->getMainCharacter()->getEveCharacterId(), 'characterName' => 'Aria Solberg', 'role' => 'owner'],
                ['characterId' => $this->ownerCorpmate->getMainCharacter()->getEveCharacterId(), 'characterName' => 'Corin Vale', 'role' => 'admin'],
                ['characterId' => $this->member->getMainCharacter()->getEveCharacterId(), 'characterName' => 'Brann Holt', 'role' => 'member'],
                ['characterId' => $this->latePilot->getMainCharacter()->getEveCharacterId(), 'characterName' => 'Fara Nyx', 'role' => 'member'],
                ['characterId' => null, 'characterName' => 'Unknown', 'role' => 'member'],
            ],
            $this->rowOf($this->ishtarBatch)['members'],
        );
    }

    public function testRowCarriesTheCorporationNameOfTheProjectOwner(): void
    {
        $this->client->loginUser($this->member, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('Corporation 98206101', $this->rowOf($this->ishtarBatch)['corporationName']);
    }

    public function testRowCorporationNameIsNullWhenTheOwnerHasNoCorporation(): void
    {
        $this->outsider->setMainCharacter(null);
        $this->em->flush();

        $this->client->loginUser($this->outsider, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->rowOf($this->outsiderBatch)['corporationName']);
    }

    public function testSoloProjectMembersAreThePilotAlone(): void
    {
        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            [['characterId' => $this->owner->getMainCharacter()->getEveCharacterId(), 'characterName' => 'Aria Solberg', 'role' => 'owner']],
            $this->rowOf($this->hecateBatch)['members'],
        );
    }

    public function testPhasesAreThePhasesOfTheProjectForTheConnectedPilot(): void
    {
        $expectedPhases = [
            ['key' => 'prepare', 'state' => 'done', 'counter' => ['done' => 1, 'total' => 1], 'blockedReason' => null],
            ['key' => 'supply', 'state' => 'blocked', 'counter' => ['done' => 0, 'total' => 3], 'blockedReason' => ['code' => 'materials_missing', 'count' => 3]],
            ['key' => 'produce', 'state' => 'current', 'counter' => ['done' => 1, 'total' => 2], 'blockedReason' => null],
            ['key' => 'sell', 'state' => 'upcoming', 'counter' => ['done' => 2, 'total' => 2], 'blockedReason' => null],
            ['key' => 'close', 'state' => 'upcoming', 'counter' => ['done' => 0, 'total' => 1], 'blockedReason' => null],
        ];

        $this->actAs($this->member);
        $this->request('GET', self::WORKSHOP_URI);
        self::assertResponseStatusCodeSame(200);

        self::assertSame($expectedPhases, $this->rowOf($this->ishtarBatch)['phases']);
    }

    public function testProfitIsAwaitingSalesWithoutAmountWhenNothingIsSold(): void
    {
        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $profit = $this->rowOf($this->soloAwaitingBatch)['profit'];
        self::assertArrayHasKey('amount', $profit);
        self::assertSame(['amount' => null, 'status' => 'awaiting_sales'], $profit);
    }

    #[Group('issue-570')]
    public function testProfitIsTheJitaForecastOfTheProjectBeforeTheFirstSale(): void
    {
        $this->ownerHasSyncedSalesFeeSkills();
        $this->ownerBuildsAtTheHub(0.0);
        $this->seedJitaSellOrderBooks([self::HECATE_TYPE_ID => [['price' => self::HECATE_JITA_PRICE, 'volume' => 10]]]);

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $profit = $this->rowOf($this->soloAwaitingBatch)['profit'];
        self::assertSame('forecast', $profit['status']);
        self::assertEqualsWithDelta(self::HECATE_JITA_NET_REVENUE, $profit['amount'], self::PROFIT_TOLERANCE);
    }

    #[Group('issue-570')]
    public function testForecastSubtractsTheEngagedCostAndTheMaterialsStillToSource(): void
    {
        $this->ownerHasSyncedSalesFeeSkills();
        $this->ownerBuildsAtTheHub(0.0);
        $this->seedJitaSellOrderBooks([self::HECATE_TYPE_ID => [['price' => self::HECATE_JITA_PRICE, 'volume' => 10]]]);
        $nocxiumLine = $this->addMaterialLine($this->soloAwaitingBatch, self::NOCXIUM_TYPE_ID, 'Nocxium', 10, 1_000.0)->setFulfilledQuantity(4);
        $this->addContribution($this->soloAwaitingMembership, $nocxiumLine, ContributionType::Material, 4, self::NOCXIUM_ENGAGED_COST, ContributionStatus::Approved);
        $this->em->flush();

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $profit = $this->rowOf($this->soloAwaitingBatch)['profit'];
        self::assertSame('forecast', $profit['status']);
        self::assertEqualsWithDelta(
            self::HECATE_JITA_NET_REVENUE - self::NOCXIUM_REMAINING_COST - self::NOCXIUM_ENGAGED_COST,
            $profit['amount'],
            self::PROFIT_TOLERANCE,
        );
    }

    #[Group('issue-570')]
    public function testForecastIsAllTheProjectNotThePartOfTheViewer(): void
    {
        $this->ownerHasSyncedSalesFeeSkills();
        $this->ownerBuildsAtTheHub(0.0);
        $this->seedJitaSellOrderBooks([self::HECATE_TYPE_ID => [['price' => self::HECATE_JITA_PRICE, 'volume' => 10]]]);
        $this->addMembership($this->soloAwaitingBatch, $this->member, ParticipantRole::Member, ParticipantStatus::Accepted);
        $this->em->flush();

        $this->client->loginUser($this->member, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $profit = $this->rowOf($this->soloAwaitingBatch)['profit'];
        self::assertSame('forecast', $profit['status']);
        self::assertEqualsWithDelta(self::HECATE_JITA_NET_REVENUE, $profit['amount'], self::PROFIT_TOLERANCE);
    }

    #[Group('issue-570')]
    public function testForecastStaysUnknownWhenTheOwnerSalesFeesAreUnknown(): void
    {
        $this->seedJitaSellOrderBooks([self::HECATE_TYPE_ID => [['price' => self::HECATE_JITA_PRICE, 'volume' => 10]]]);

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['amount' => null, 'status' => 'awaiting_sales'], $this->rowOf($this->soloAwaitingBatch)['profit']);
    }

    #[Group('issue-570')]
    public function testForecastStaysUnknownWhenAMaterialStillToSourceHasNoPrice(): void
    {
        $this->ownerHasSyncedSalesFeeSkills();
        $this->seedJitaSellOrderBooks([self::HECATE_TYPE_ID => [['price' => self::HECATE_JITA_PRICE, 'volume' => 10]]]);
        $this->addMaterialLine($this->soloAwaitingBatch, self::NOCXIUM_TYPE_ID, 'Nocxium', 10, null);
        $this->em->flush();

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['amount' => null, 'status' => 'awaiting_sales'], $this->rowOf($this->soloAwaitingBatch)['profit']);
    }

    #[Group('issue-570')]
    public function testForecastNeverReplacesTheProfitOfAProjectWithASale(): void
    {
        $this->ownerHasSyncedSalesFeeSkills();
        $this->seedJitaSellOrderBooks([self::HECATE_TYPE_ID => [['price' => self::HECATE_JITA_PRICE, 'volume' => 10]]]);

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('final', $this->rowOf($this->soloSoldBatch)['profit']['status']);
    }

    public function testProfitIsTheProfitPartOfTheOwnerWhileProductsRemainToSell(): void
    {
        $this->ishtarJobLine->setRequiredQuantity(self::ISHTAR_UNITS_TO_SELL);
        $this->em->flush();

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $profit = $this->rowOf($this->ishtarBatch)['profit'];
        self::assertSame('provisional', $profit['status']);
        self::assertEqualsWithDelta(self::OWNER_PROVISIONAL_PROFIT_PART, $profit['amount'], self::PROFIT_TOLERANCE);
    }

    public function testProfitIsTheProfitPartOfTheMemberNotOfTheOwner(): void
    {
        $this->ishtarJobLine->setRequiredQuantity(self::ISHTAR_UNITS_TO_SELL);
        $this->em->flush();

        $this->client->loginUser($this->member, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $profit = $this->rowOf($this->ishtarBatch)['profit'];
        self::assertSame('provisional', $profit['status']);
        self::assertEqualsWithDelta(self::MEMBER_PROVISIONAL_PROFIT_PART, $profit['amount'], self::PROFIT_TOLERANCE);
    }

    public function testProfitIsFinalWhenEverythingIsSold(): void
    {
        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $profit = $this->rowOf($this->soloSoldBatch)['profit'];
        self::assertSame('final', $profit['status']);
        self::assertEqualsWithDelta(self::SOLO_FINAL_PROFIT, $profit['amount'], self::PROFIT_TOLERANCE);
    }

    public function testProfitIsUnknownWhenTheFeesOfTheProjectAreUnknown(): void
    {
        $this->addContribution($this->hecateOwnerMembership, $this->hecateTritaniumLine, ContributionType::Material, 40_000, 176_000.0, ContributionStatus::Approved);
        $this->em->flush();

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $profit = $this->rowOf($this->hecateBatch)['profit'];
        self::assertArrayHasKey('amount', $profit);
        self::assertSame(['amount' => null, 'status' => 'unknown'], $profit);
    }

    public function testProfitIsUnknownForAMemberWithoutApprovedContribution(): void
    {
        $this->addMembership($this->ishtarBatch, $this->ownerCorpmate, ParticipantRole::Member, ParticipantStatus::Accepted);
        $this->em->flush();

        $this->client->loginUser($this->ownerCorpmate, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $profit = $this->rowOf($this->ishtarBatch)['profit'];
        self::assertArrayHasKey('amount', $profit);
        self::assertSame(['amount' => null, 'status' => 'unknown'], $profit);
    }

    public function testEngagedCapitalIsTheApprovedCostOfTheOwnerAloneNotOfTheMember(): void
    {
        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(self::OWNER_ISHTAR_APPROVED_COST, $this->rowOf($this->ishtarBatch)['engagedCapital']);
    }

    public function testEngagedCapitalOfAMemberLeavesOutHisPendingContributions(): void
    {
        $this->client->loginUser($this->member, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(self::MEMBER_ISHTAR_APPROVED_COST, $this->rowOf($this->ishtarBatch)['engagedCapital']);
    }

    public function testEngagedCapitalOfASoloProjectIsItsApprovedCost(): void
    {
        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(self::SOLO_APPROVED_COST, $this->rowOf($this->soloSoldBatch)['engagedCapital']);
    }

    public function testEngagedCapitalIsZeroWhenThePilotHasNoApprovedContribution(): void
    {
        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $row = $this->rowOf($this->soloAwaitingBatch);
        self::assertArrayHasKey('engagedCapital', $row);
        self::assertSame(0.0, $row['engagedCapital']);
    }

    public function testEngagedCapitalIsUnknownWhenAContributionHasNoEstimatedValue(): void
    {
        $this->addContribution($this->hecateOwnerMembership, $this->hecateTritaniumLine, ContributionType::Material, 40_000, 176_000.0, ContributionStatus::Approved)
            ->setEstimatedValue(null);
        $this->em->flush();

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $row = $this->rowOf($this->hecateBatch);
        self::assertArrayHasKey('engagedCapital', $row);
        self::assertNull($row['engagedCapital']);
    }

    #[Group('issue-2159')]
    public function testForecastSubtractsTheTransportOfTheProductsToJita(): void
    {
        $this->ownerHasSyncedSalesFeeSkills();
        $this->ownerBuildsAtTheHub(self::EXPORT_COST_PER_M3);
        $this->seedJitaSellOrderBooks([self::HECATE_TYPE_ID => [['price' => self::HECATE_JITA_PRICE, 'volume' => 10]]]);

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        $profit = $this->rowOf($this->soloAwaitingBatch)['profit'];
        self::assertSame('forecast', $profit['status']);
        self::assertEqualsWithDelta(self::HECATE_JITA_NET_REVENUE - self::HECATE_JITA_TRANSPORT_COST, $profit['amount'], self::PROFIT_TOLERANCE);
    }

    #[Group('issue-2159')]
    public function testForecastStaysUnknownWhenTheProductsHaveNoKnownLocation(): void
    {
        $this->ownerHasSyncedSalesFeeSkills();
        $this->seedJitaSellOrderBooks([self::HECATE_TYPE_ID => [['price' => self::HECATE_JITA_PRICE, 'volume' => 10]]]);

        $this->client->loginUser($this->owner, 'api');
        $this->request('GET', self::WORKSHOP_URI);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['amount' => null, 'status' => 'awaiting_sales'], $this->rowOf($this->soloAwaitingBatch)['profit']);
    }

    private function ownerBuildsAtTheHub(float $exportCostPerCubicMeter): void
    {
        $this->em->persist((new IndustryUserSettings())->setUser($this->owner)->setFavoriteManufacturingSystemId(self::HUB_SOLAR_SYSTEM_ID)->setCourierHubSolarSystemId(self::HUB_SOLAR_SYSTEM_ID)->setExportCostPerM3($exportCostPerCubicMeter));
        $this->em->flush();
        self::getContainer()->get(TypePackagedVolumeRepository::class)->upsert(self::HECATE_TYPE_ID, self::HECATE_PACKAGED_VOLUME, new \DateTimeImmutable('2026-12-01'));
    }

    private function ownerHasSyncedSalesFeeSkills(): void
    {
        $seller = $this->owner->getMainCharacter();
        $seller->setStandingsSyncedAt(new \DateTimeImmutable('2026-11-08T18:00:00+00:00'));
        foreach ([CachedCharacterSkill::SKILL_ACCOUNTING, CachedCharacterSkill::SKILL_BROKER_RELATIONS] as $skillId) {
            $this->em->persist(
                (new CachedCharacterSkill())
                    ->setCharacter($seller)
                    ->setSkillId($skillId)
                    ->setLevel(5)
                    ->setIsManual(false)
                    ->setCachedAt(new \DateTimeImmutable('2026-11-08T18:00:00+00:00')),
            );
        }
        $this->em->flush();
    }

    private function enrollTeamOnIshtarBatch(): void
    {
        $this->latePilot = $this->persistPilot('Fara Nyx', self::MEMBER_CORPORATION_ID);
        $this->pilotWithoutMainCharacter = new User();
        $this->em->persist($this->pilotWithoutMainCharacter);

        $this->joinedAt($this->ownerMembership, '2026-10-01T08:00:00+00:00');
        $this->joinedAt($this->memberMembership, '2026-10-05T08:00:00+00:00');
        $this->joinedAt($this->addMembership($this->ishtarBatch, $this->latePilot, ParticipantRole::Member, ParticipantStatus::Accepted), '2026-10-09T08:00:00+00:00');
        $this->joinedAt($this->addMembership($this->ishtarBatch, $this->pilotWithoutMainCharacter, ParticipantRole::Member, ParticipantStatus::Accepted), '2026-10-10T08:00:00+00:00');
        $this->joinedAt($this->addMembership($this->ishtarBatch, $this->ownerCorpmate, ParticipantRole::Admin, ParticipantStatus::Accepted), '2026-10-08T08:00:00+00:00');
        $this->joinedAt($this->pendingMembership, '2026-10-02T08:00:00+00:00');
        $this->em->flush();
    }

    private function joinedAt(IndustryProjectParticipant $membership, string $joinedAt): void
    {
        (new \ReflectionProperty(IndustryProjectParticipant::class, 'joinedAt'))->setValue($membership, new \DateTimeImmutable($joinedAt));
    }

    /**
     * @param list<IndustryProject> $projects
     *
     * @return list<string>
     */
    private function sortedIds(array $projects): array
    {
        $ids = array_map(static fn (IndustryProject $project): string => $project->getId()->toRfc4122(), $projects);
        sort($ids);

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function sortedResponseProjectIds(): array
    {
        $ids = array_column($this->responseJson(), 'projectId');
        sort($ids);

        return $ids;
    }

    private function rowOf(IndustryProject $project): array
    {
        $rows = array_values(array_filter(
            $this->responseJson(),
            static fn (array $row): bool => $row['projectId'] === $project->getId()->toRfc4122(),
        ));
        self::assertCount(1, $rows);

        return $rows[0];
    }
}
