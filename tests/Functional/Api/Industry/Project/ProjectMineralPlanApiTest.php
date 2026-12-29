<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\IndustryProjectJobMatch;
use App\Entity\ReprocessingProfile;
use App\Entity\User;
use App\Enum\MineralPlan;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

#[Group('issue-1804')]
final class ProjectMineralPlanApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use SeedsMineralPlanScenario;

    private const array PLAN_KEYS = ['choice', 'minerals', 'oreMix', 'unavailableReason', 'unknownFamilies', 'unpricedOreCount', 'startedJobConsumptionUnknown'];
    private const array ORE_MIX_KEYS = [
        'deliveredCost', 'direct', 'excludesRefineryTax', 'indicativeNetCost', 'missingData', 'ores', 'refineryTax', 'surplus', 'surplusValue', 'volume', 'warnings',
    ];
    private const array ORE_LINE_KEYS = ['deliveredCost', 'lots', 'market', 'quantity', 'structureFallback', 'typeId', 'typeName', 'volume'];
    private const float DELTA = 0.01;
    private const int RUNS_NOT_IN_THE_PLAN = 999;
    private const float VELDSPAR_COST = 44_000.0;
    private const float NOCXIUM_DIRECT_COST = 480_000.0;
    private const float TRITANIUM_SURPLUS_VALUE = 400.0;
    private const float REFINERY_TAX_AT_TEN_PERCENT = 7_260.0;

    protected function setUp(): void
    {
        $this->setUpMineralPlanScenario();
        $this->persistReprocessingProfile($this->member, [self::SIMPLE_ORE_PROCESSING => 5]);
    }

    public function testParticipantReadsTheOreMixPlanOfTheWholeMineralBasketAndTheMineralsChoiceByDefault(): void
    {
        $body = $this->readPlanAs($this->member);

        foreach (self::PLAN_KEYS as $key) {
            self::assertArrayHasKey($key, $body);
        }
        self::assertSame(['minerals', 0, []], [$body['choice'], $body['unpricedOreCount'], $body['unknownFamilies']]);
        self::assertNull($body['unavailableReason']);
        self::assertFalse($body['startedJobConsumptionUnknown']);
        self::assertSame([], $body['minerals']['missingData']);
        self::assertEqualsWithDelta([self::MINERALS_DELIVERED_COST, self::MINERALS_VOLUME], [$body['minerals']['deliveredCost'], $body['minerals']['volume']], self::DELTA);

        $mix = $body['oreMix'];
        foreach (self::ORE_MIX_KEYS as $key) {
            self::assertArrayHasKey($key, $mix);
        }
        self::assertEqualsWithDelta(
            [self::ORE_MIX_DELIVERED_COST, self::ORE_MIX_VOLUME, self::TRITANIUM_SURPLUS_VALUE, self::ORE_MIX_DELIVERED_COST - self::TRITANIUM_SURPLUS_VALUE],
            [$mix['deliveredCost'], $mix['volume'], $mix['surplusValue'], $mix['indicativeNetCost']],
            self::DELTA,
        );
        self::assertNull($mix['refineryTax']);
        self::assertTrue($mix['excludesRefineryTax']);
        self::assertSame([[], []], [$mix['missingData'], $mix['warnings']]);

        self::assertCount(1, $mix['ores']);
        $oreLine = $mix['ores'][0];
        $oreLineKeys = array_keys($oreLine);
        sort($oreLineKeys);
        self::assertSame(self::ORE_LINE_KEYS, $oreLineKeys);
        self::assertSame(
            [self::COMPRESSED_VELDSPAR, 'Compressed Veldspar', self::VELDSPAR_LOTS, self::VELDSPAR_LOTS * self::VELDSPAR_LOT_SIZE, 'jita', false],
            [$oreLine['typeId'], $oreLine['typeName'], $oreLine['lots'], $oreLine['quantity'], $oreLine['market'], $oreLine['structureFallback']],
        );
        self::assertEqualsWithDelta([275.0, self::VELDSPAR_COST], [$oreLine['volume'], $oreLine['deliveredCost']], self::DELTA);

        self::assertCount(1, $mix['direct']);
        self::assertSame([self::NOCXIUM_TYPE_ID, 'Nocxium', self::NOCXIUM_REQUIRED, 'jita'], [$mix['direct'][0]['typeId'], $mix['direct'][0]['typeName'], $mix['direct'][0]['quantity'], $mix['direct'][0]['market']]);
        self::assertEqualsWithDelta(self::NOCXIUM_DIRECT_COST, $mix['direct'][0]['deliveredCost'], self::DELTA);

        self::assertCount(1, $mix['surplus']);
        self::assertSame([self::TRITANIUM_TYPE_ID, 'Tritanium', 100], [$mix['surplus'][0]['typeId'], $mix['surplus'][0]['typeName'], $mix['surplus'][0]['quantity']]);
        self::assertEqualsWithDelta(self::TRITANIUM_SURPLUS_VALUE, $mix['surplus'][0]['jitaBuyValue'], self::DELTA);
        self::assertSame([], $this->esiRequests);
    }

    #[Group('issue-1824')]
    public function testStartedJobOnAStructureNoLongerConfiguredMakesTheConsumptionUnknownOnBothSourcingReads(): void
    {
        $this->ramJobLine->setPlannedStructureId(Uuid::v7()->toRfc4122());

        self::assertSame([true, true], $this->startedJobConsumptionUnknownOfBothSourcingReads());
    }

    #[Group('issue-1825')]
    public function testStartedJobThatTheCurrentPlanNoLongerGivesKeepsTheConsumptionKnownOnBothSourcingReads(): void
    {
        self::assertSame([false, false], $this->startedJobConsumptionUnknownOfBothSourcingReads());
    }

    private function startedJobConsumptionUnknownOfBothSourcingReads(): array
    {
        $this->ramJobLine->setRuns(self::RUNS_NOT_IN_THE_PLAN);
        $link = (new IndustryProjectJobMatch())->setEsiJobId(1_824_001)->setRuns(1)->setStatus('active')->setManual(true);
        $this->ramJobLine->addJobMatch($link);
        $this->em->persist($link);
        $this->em->flush();

        $mineralPlan = $this->readPlanAs($this->member);
        $this->actAs($this->member);
        $this->request('GET', '/api/industry/projects/'.$this->ishtarBatch->getId()->toRfc4122().'/material-sourcing');

        self::assertResponseStatusCodeSame(200);

        return [$mineralPlan['startedJobConsumptionUnknown'], $this->responseJson()['startedJobConsumptionUnknown']];
    }

    public function testRefineryTaxPercentIsAddedToTheOreMixAndTheMixStopsExcludingIt(): void
    {
        $body = $this->readPlanAs($this->member, '?refineryTaxPercent=10');

        $mix = $body['oreMix'];
        self::assertEqualsWithDelta(
            [self::REFINERY_TAX_AT_TEN_PERCENT, self::ORE_MIX_DELIVERED_COST + self::REFINERY_TAX_AT_TEN_PERCENT, self::ORE_MIX_VOLUME],
            [$mix['refineryTax'], $mix['deliveredCost'], $mix['volume']],
            self::DELTA,
        );
        self::assertFalse($mix['excludesRefineryTax']);
        self::assertEqualsWithDelta(self::MINERALS_DELIVERED_COST, $body['minerals']['deliveredCost'], self::DELTA);

        $withoutTax = $this->readPlanAs($this->member, '?refineryTaxPercent=0', true)['oreMix'];
        self::assertEqualsWithDelta([0.0, self::ORE_MIX_DELIVERED_COST], [$withoutTax['refineryTax'], $withoutTax['deliveredCost']], self::DELTA);
        self::assertFalse($withoutTax['excludesRefineryTax']);
        self::assertSame([], $this->esiRequests);
    }

    public function testRefineryTaxPercentOutsideZeroToOneHundredOrNotANumberIsABadRequest(): void
    {
        foreach (['101', '-1', '100.5', 'abc', ''] as $refineryTaxPercent) {
            $this->actAs($this->member);
            $this->request('GET', $this->mineralPlanUri().'?refineryTaxPercent='.$refineryTaxPercent);
            self::assertResponseStatusCodeSame(400, 'refineryTaxPercent='.$refineryTaxPercent);
        }
    }

    public function testWithoutReprocessingProfileTheOreMixIsUnavailableAndTheMineralsPlanIsUnchangedAndAFailedProfileSaysSo(): void
    {
        $withoutProfile = $this->readPlanAs($this->owner);

        self::assertArrayHasKey('oreMix', $withoutProfile);
        self::assertNull($withoutProfile['oreMix']);
        self::assertSame(['profile_missing', 'minerals', 0, []], [$withoutProfile['unavailableReason'], $withoutProfile['choice'], $withoutProfile['unpricedOreCount'], $withoutProfile['unknownFamilies']]);
        self::assertEqualsWithDelta([self::MINERALS_DELIVERED_COST, self::MINERALS_VOLUME], [$withoutProfile['minerals']['deliveredCost'], $withoutProfile['minerals']['volume']], self::DELTA);

        $this->persistFailedReprocessingProfile($this->owner);
        $withFailedProfile = $this->readPlanAs($this->owner, '', true);

        self::assertArrayHasKey('oreMix', $withFailedProfile);
        self::assertNull($withFailedProfile['oreMix']);
        self::assertSame('profile_failed', $withFailedProfile['unavailableReason']);
        self::assertEqualsWithDelta(self::MINERALS_DELIVERED_COST, $withFailedProfile['minerals']['deliveredCost'], self::DELTA);
        self::assertSame([], $this->esiRequests);
    }

    public function testOreOfAFamilyWithoutKnownLevelIsExcludedAndItsSkillIsListedAsUnknownFamily(): void
    {
        $this->seedCompressedOre(self::COMPRESSED_PLAGIOCLASE, 'Compressed Plagioclase', 150, 0.07, self::COHERENT_ORE_PROCESSING, [self::TRITANIUM_TYPE_ID => 500]);
        $this->em->flush();
        $this->seedJitaSellPrices([self::COMPRESSED_PLAGIOCLASE => self::CHEAP_ORE_JITA_PRICE]);

        $body = $this->readPlanAs($this->member);

        self::assertNull($body['unavailableReason']);
        self::assertSame([['skillTypeId' => self::COHERENT_ORE_PROCESSING, 'skillName' => 'Coherent Ore Processing']], $body['unknownFamilies']);
        self::assertSame([self::COMPRESSED_VELDSPAR], array_column($body['oreMix']['ores'], 'typeId'));
        self::assertEqualsWithDelta(self::ORE_MIX_DELIVERED_COST, $body['oreMix']['deliveredCost'], self::DELTA);
        self::assertSame([], $this->esiRequests);
    }

    public function testIceAndMoonOreAreNeverCandidatesWhateverTheirPriceAndKnownFamilies(): void
    {
        $this->persistedProfileOf($this->member)->setOreProcessingLevels([self::SIMPLE_ORE_PROCESSING => 5, self::ICE_PROCESSING => 5]);
        $this->seedCompressedOre(self::COMPRESSED_BLUE_ICE, 'Compressed Blue Ice', 50, 0.1, self::ICE_PROCESSING, [self::TRITANIUM_TYPE_ID => 300, self::HEAVY_WATER => 100]);
        $this->seedCompressedOre(self::COMPRESSED_BITUMENS, 'Compressed Bitumens', 200, 0.12, self::SIMPLE_ORE_PROCESSING, [self::TRITANIUM_TYPE_ID => 450, self::HYDROCARBONS => 60]);
        $this->em->flush();
        $this->seedJitaSellPrices([self::COMPRESSED_BLUE_ICE => self::CHEAP_ORE_JITA_PRICE, self::COMPRESSED_BITUMENS => self::CHEAP_ORE_JITA_PRICE]);

        $body = $this->readPlanAs($this->member);

        self::assertSame([self::COMPRESSED_VELDSPAR], array_column($body['oreMix']['ores'], 'typeId'));
        self::assertEqualsWithDelta(self::ORE_MIX_DELIVERED_COST, $body['oreMix']['deliveredCost'], self::DELTA);
        self::assertSame([0, []], [$body['unpricedOreCount'], $body['unknownFamilies']]);
    }

    public function testOreWithoutJitaPriceIsCountedAsUnpricedAndLeftOutOfTheOreMixWithoutAnyEsiRequest(): void
    {
        $this->seedCompressedOre(self::COMPRESSED_PYROXERES, 'Compressed Pyroxeres', 100, 0.06, self::SIMPLE_ORE_PROCESSING, [self::TRITANIUM_TYPE_ID => 300]);
        $this->em->flush();

        $body = $this->readPlanAs($this->member);

        self::assertNull($body['unavailableReason']);
        self::assertSame(1, $body['unpricedOreCount']);
        self::assertSame([self::COMPRESSED_VELDSPAR], array_column($body['oreMix']['ores'], 'typeId'));
        self::assertSame([], $this->esiRequests);
    }

    public function testChoiceStoredOnTheProjectIsReadBackWhileTheOreMixPlanStaysAvailable(): void
    {
        $this->ishtarBatch->chooseMineralPlan(MineralPlan::OreMix);
        $this->em->flush();

        $body = $this->readPlanAs($this->member);

        self::assertSame('ore_mix', $body['choice']);
        self::assertEqualsWithDelta(self::ORE_MIX_DELIVERED_COST, $body['oreMix']['deliveredCost'], self::DELTA);
    }

    public function testPilotOfAnotherCorporationAndPendingMemberAreRefusedAnUnknownProjectIsNotFoundAndAnAnonymousVisitorIsUnauthorized(): void
    {
        foreach ([$this->outsider, $this->pendingMember] as $refused) {
            $this->actAs($refused);
            $this->request('GET', $this->mineralPlanUri());

            self::assertResponseStatusCodeSame(403);
            self::assertSame([403, 'You do not have access to this project'], $this->errorDetail());
        }

        $this->actAs($this->owner);
        $this->request('GET', $this->mineralPlanUri(Uuid::v7()->toRfc4122()));

        self::assertResponseStatusCodeSame(404);
        self::assertSame([404, 'Project not found'], $this->errorDetail());

        $this->client->request('GET', $this->mineralPlanUri(), server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    private function readPlanAs(User $user, string $query = '', bool $seedPriceCachesAgain = false): array
    {
        $this->actAs($user);
        if ($seedPriceCachesAgain) {
            $this->seedPriceCachesAgain();
        }
        $this->request('GET', $this->mineralPlanUri().$query);

        self::assertResponseStatusCodeSame(200);

        return $this->responseJson();
    }

    private function seedPriceCachesAgain(): void
    {
        $this->seedJitaSellPrices([]);
        $this->seedJitaBuyOrderBooks([
            self::TRITANIUM_TYPE_ID => [['price' => self::TRITANIUM_JITA_BUY_PRICE, 'volume' => 10_000_000]],
        ]);
        $this->seedAdjustedPrices([self::TRITANIUM_TYPE_ID => self::TRITANIUM_ADJUSTED_PRICE]);
    }

    private function persistedProfileOf(User $user): ReprocessingProfile
    {
        return $this->em->getRepository(ReprocessingProfile::class)->findOneBy(['user' => $user]);
    }
}
