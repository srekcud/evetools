<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\CachedWalletTransaction;
use App\Entity\EveToken;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectCourierContract;
use App\Entity\IndustryProjectPurchase;
use App\Entity\IndustryUserSettings;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\Sde\MapConstellation;
use App\Entity\Sde\MapRegion;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\Sde\MapSolarSystemJump;
use App\Entity\Sde\StaStation;
use App\Enum\ParticipantRole;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

#[Group('issue-351')]
final class ProjectCourierApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;

    private const int JITA_SYSTEM_ID = 30_000_142;
    private const int PERIMETER_SYSTEM_ID = 30_000_144;
    private const int URLEN_SYSTEM_ID = 30_000_139;
    private const int AMARR_SYSTEM_ID = 30_002_187;
    private const int HUB_SYSTEM_ID = 30_000_772;
    private const int REGION_ID = 10_000_002;
    private const int CONSTELLATION_ID = 20_000_020;
    private const int JITA_STATION = 60_003_760;
    private const int AMARR_STATION = 60_008_494;
    private const int WORKSHOP_STRUCTURE = 1_035_466_617_946;
    private const int IN_TRANSIT_CONTRACT_ID = 351_501;
    private const int OUTSTANDING_CONTRACT_ID = 351_502;
    private const int TOO_OLD_CONTRACT_ID = 351_503;
    private const int ITEM_EXCHANGE_CONTRACT_ID = 351_504;
    private const int CATEGORY_ID = 999_351_001;
    private const int GROUP_ID = 999_351_002;
    private const float TRITANIUM_VOLUME = 0.01;
    private const float MORPHITE_VOLUME = 0.5;
    private const float NOCXIUM_VOLUME = 0.05;

    private EsiClient&Stub $esiClient;
    private array $contractsByEveCharacterId = [];
    private int $nextTransactionId = 351_000_001;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->memberMembership->setRole(ParticipantRole::Admin);
        $this->seedVolumesRouteAndFavoriteSystem();
        $this->purchaseOn($this->tritaniumLine, 1_000, 4_400.0);
        $this->purchaseOn($this->tritaniumLine, 500, 2_150.0);
        $this->purchaseOn($this->morphiteLine, 20, 370_000.0);
        $this->giveTheOwnerPilotAToken();
        $this->em->flush();
        $this->replaceEsi();
        $this->contractsByEveCharacterId[$this->ownerEveCharacterId()] = [
            $this->contract(self::IN_TRANSIT_CONTRACT_ID, 'courier', 'in_progress', '+1 minute', 40.0, 9_000.0, 5_000_000.0),
            $this->contract(self::OUTSTANDING_CONTRACT_ID, 'courier', 'outstanding', '+2 minutes', 25.0, 20_000.0, 376_550.0),
            $this->contract(self::TOO_OLD_CONTRACT_ID, 'courier', 'finished', '-2 days', 25.0, 7_500.0, 376_550.0),
            $this->contract(self::ITEM_EXCHANGE_CONTRACT_ID, 'item_exchange', 'outstanding', '+3 minutes', 25.0, 7_500.0, 376_550.0),
        ];
    }

    public function testOwnerReadsTheQuoteTheLinesWithoutLinkAndTheCandidatesOfTheProject(): void
    {
        $this->actAs($this->owner);
        $this->request('GET', $this->courierUri());

        self::assertResponseStatusCodeSame(200);
        $body = $this->responseJson();
        self::assertSame(
            [
                $this->ishtarBatch->getId()->toRfc4122(), 25.0, 376_550, 20_000, 3, 'ready', [], 3, 7,
                self::JITA_SYSTEM_ID, 'Jita', self::HUB_SYSTEM_ID, 'C-J6MT', self::PERIMETER_SYSTEM_ID, 'Perimeter', true, null,
            ],
            [
                $body['id'], $body['volumeCubicMeters'], $body['collateral'], $body['reward'], $body['jumps'], $body['quoteStatus'], $body['missingVolumeTypeIds'],
                $body['daysToComplete'], $body['expirationDays'],
                $body['originSolarSystemId'], $body['originSolarSystemName'], $body['courierHubSolarSystemId'], $body['courierHubSolarSystemName'], $body['workshopSolarSystemId'], $body['workshopSolarSystemName'], $body['canLink'], $body['contract'],
            ],
        );
        self::assertSame(
            [[self::TRITANIUM_TYPE_ID, 1_500, 'not_shipped'], [self::MORPHITE_TYPE_ID, 20, 'not_shipped']],
            $this->linesOf($body),
        );
        self::assertSame(
            [
                [self::OUTSTANDING_CONTRACT_ID, $this->ownerEveCharacterId(), 'waiting', 25.0, 20_000.0, 376_550.0, self::JITA_STATION, self::WORKSHOP_STRUCTURE, true],
                [self::IN_TRANSIT_CONTRACT_ID, $this->ownerEveCharacterId(), 'in_transit', 40.0, 9_000.0, 5_000_000.0, self::JITA_STATION, self::WORKSHOP_STRUCTURE, false],
            ],
            array_map(static fn (array $candidate): array => [
                $candidate['contractId'], $candidate['characterId'], $candidate['state'], $candidate['volume'], $candidate['reward'], $candidate['collateral'],
                $candidate['startLocationId'], $candidate['endLocationId'], $candidate['matchesQuote'],
            ], $body['candidates']),
        );
    }

    #[Group('issue-1084')]
    public function testPurchasesFromAnotherHubAreLeftOutOfTheJitaQuoteAndManualPurchasesAreListedAsUnknownOrigin(): void
    {
        $this->purchaseOn($this->nocxiumLine, 100, 5_000_000.0, self::AMARR_STATION);
        $this->purchaseOn($this->tritaniumLine, 300, 1_290.0, null);
        $this->em->flush();
        $this->linkContractDirectly(self::IN_TRANSIT_CONTRACT_ID);

        $this->actAs($this->owner);
        $this->request('GET', $this->courierUri());

        self::assertResponseStatusCodeSame(200);
        $body = $this->responseJson();
        self::assertSame(
            [self::JITA_SYSTEM_ID, 'Jita', 25.0, 376_550, 20_000, 3, 'ready', []],
            [$body['originSolarSystemId'], $body['originSolarSystemName'], $body['volumeCubicMeters'], $body['collateral'], $body['reward'], $body['jumps'], $body['quoteStatus'], $body['missingVolumeTypeIds']],
        );
        self::assertArrayNotHasKey('otherOrigins', $body);
        self::assertSame(
            [[self::AMARR_SYSTEM_ID, 'Amarr', self::NOCXIUM_TYPE_ID, 'Nocxium', 100]],
            array_map(static fn (array $line): array => [$line['solarSystemId'], $line['solarSystemName'], $line['typeId'], $line['typeName'], $line['quantity']], $body['otherOriginLines']),
        );
        self::assertSame(
            [[self::TRITANIUM_TYPE_ID, 'Tritanium', 300]],
            array_map(static fn (array $line): array => [$line['typeId'], $line['typeName'], $line['quantity']], $body['unknownOriginLines']),
        );
        self::assertSame(
            [[self::TRITANIUM_TYPE_ID, 1_500, 'in_transit'], [self::MORPHITE_TYPE_ID, 20, 'in_transit']],
            $this->linesOf($body),
        );
        self::assertSame([self::IN_TRANSIT_CONTRACT_ID, 'in_transit'], [$body['contract']['contractId'], $body['contract']['state']]);
        self::assertSame(
            [[self::OUTSTANDING_CONTRACT_ID, true], [self::IN_TRANSIT_CONTRACT_ID, false]],
            array_map(static fn (array $candidate): array => [$candidate['contractId'], $candidate['matchesQuote']], $body['candidates']),
        );
    }

    #[Group('issue-1022')]
    public function testProjectWithOnlyManualPurchasesHasNoOriginAndListsThemAsUnknownOrigin(): void
    {
        $this->purchaseOn($this->hecateTritaniumLine, 2_000, 8_800.0, null);
        $this->em->flush();

        $this->actAs($this->owner);
        $this->request('GET', $this->projectUri($this->hecateBatch).'/courier');

        self::assertResponseStatusCodeSame(200);
        $body = $this->responseJson();
        self::assertArrayHasKey('originSolarSystemId', $body);
        self::assertNull($body['originSolarSystemId']);
        self::assertArrayHasKey('originSolarSystemName', $body);
        self::assertNull($body['originSolarSystemName']);
        self::assertSame(['no_purchases', [], []], [$body['quoteStatus'], $body['otherOriginLines'], $body['lines']]);
        self::assertSame(
            [[self::TRITANIUM_TYPE_ID, 'Tritanium', 2_000]],
            array_map(static fn (array $line): array => [$line['typeId'], $line['typeName'], $line['quantity']], $body['unknownOriginLines']),
        );
    }

    public function testOwnerLinksTheInTransitContractThenReadsItsStateOnTheContractAndOnEveryLine(): void
    {
        $this->actAs($this->owner);
        $this->request('POST', $this->linkUri(), ['contractId' => self::IN_TRANSIT_CONTRACT_ID]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([[self::IN_TRANSIT_CONTRACT_ID, $this->ownerEveCharacterId()]], $this->storedLinks());

        $this->actAs($this->owner);
        $this->request('GET', $this->courierUri());

        self::assertResponseStatusCodeSame(200);
        $body = $this->responseJson();
        self::assertSame(
            [self::IN_TRANSIT_CONTRACT_ID, $this->ownerEveCharacterId(), 'in_transit', null, 40.0, 9_000.0, 5_000_000.0],
            [
                $body['contract']['contractId'], $body['contract']['characterId'], $body['contract']['state'], $body['contract']['unknownReason'],
                $body['contract']['volume'], $body['contract']['reward'], $body['contract']['collateral'],
            ],
        );
        self::assertSame(
            [[self::TRITANIUM_TYPE_ID, 1_500, 'in_transit'], [self::MORPHITE_TYPE_ID, 20, 'in_transit']],
            $this->linesOf($body),
        );
    }

    public function testLinkingAnotherContractReplacesThePreviousLink(): void
    {
        $this->actAs($this->owner);
        $this->request('POST', $this->linkUri(), ['contractId' => self::IN_TRANSIT_CONTRACT_ID]);
        $this->actAs($this->owner);
        $this->request('POST', $this->linkUri(), ['contractId' => self::OUTSTANDING_CONTRACT_ID]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([[self::OUTSTANDING_CONTRACT_ID, $this->ownerEveCharacterId()]], $this->storedLinks());

        $this->actAs($this->owner);
        $this->request('GET', $this->courierUri());

        self::assertSame([self::OUTSTANDING_CONTRACT_ID, 'waiting'], [$this->responseJson()['contract']['contractId'], $this->responseJson()['contract']['state']]);
    }

    public function testOwnerUnlinksTheContractAndTheLinesAreNotShippedAgain(): void
    {
        $this->linkContractDirectly(self::IN_TRANSIT_CONTRACT_ID);
        $this->actAs($this->owner);
        $this->request('DELETE', $this->linkUri());

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->storedLinks());

        $this->actAs($this->owner);
        $this->request('GET', $this->courierUri());

        $body = $this->responseJson();
        self::assertNull($body['contract']);
        self::assertSame(
            [[self::TRITANIUM_TYPE_ID, 1_500, 'not_shipped'], [self::MORPHITE_TYPE_ID, 20, 'not_shipped']],
            $this->linesOf($body),
        );
    }

    public function testAcceptedAdminWhoIsNotTheOwnerReadsTheLinkedContractWithoutCandidates(): void
    {
        $this->linkContractDirectly(self::IN_TRANSIT_CONTRACT_ID);
        $this->actAs($this->member);
        $this->request('GET', $this->courierUri());

        self::assertResponseStatusCodeSame(200);
        $body = $this->responseJson();
        self::assertSame(
            [false, [], self::IN_TRANSIT_CONTRACT_ID, 'in_transit', 20_000],
            [$body['canLink'], $body['candidates'], $body['contract']['contractId'], $body['contract']['state'], $body['reward']],
        );
    }

    public function testAcceptedAdminWhoIsNotTheOwnerIsDeniedLinkingAndUnlinking(): void
    {
        $this->linkContractDirectly(self::IN_TRANSIT_CONTRACT_ID);
        $this->actAs($this->member);

        $this->request('POST', $this->linkUri(), ['contractId' => self::OUTSTANDING_CONTRACT_ID]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([403, 'Only the project owner can perform this action'], $this->errorDetail());

        $this->actAs($this->member);
        $this->request('DELETE', $this->linkUri());
        self::assertResponseStatusCodeSame(403);
        self::assertSame([403, 'Only the project owner can perform this action'], $this->errorDetail());
        self::assertSame([[self::IN_TRANSIT_CONTRACT_ID, $this->ownerEveCharacterId()]], $this->storedLinks());
    }

    public function testLinkingAContractThatIsNotACourierContractIsRefusedAndKeepsNoLink(): void
    {
        $this->actAs($this->owner);
        $this->request('POST', $this->linkUri(), ['contractId' => self::ITEM_EXCHANGE_CONTRACT_ID]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame([], $this->storedLinks());
    }

    public function testUnknownProjectIsNotFoundWhateverTheRights(): void
    {
        $this->actAs($this->outsider);
        $this->request('GET', '/api/industry/projects/'.Uuid::v4()->toRfc4122().'/courier');

        self::assertResponseStatusCodeSame(404);
        self::assertSame([404, 'Project not found'], $this->errorDetail());
    }

    private function courierUri(): string
    {
        return $this->projectUri($this->ishtarBatch).'/courier';
    }

    private function linkUri(): string
    {
        return $this->projectUri($this->ishtarBatch).'/courier-contract';
    }

    private function ownerEveCharacterId(): int
    {
        return $this->owner->getMainCharacter()->getEveCharacterId();
    }

    private function linesOf(array $body): array
    {
        $lines = array_map(
            static fn (array $line): array => [$line['typeId'], $line['purchasedQuantity'], $line['transportState']],
            $body['lines'],
        );
        sort($lines);

        return $lines;
    }

    private function storedLinks(): array
    {
        $this->em->clear();
        $links = $this->em->getRepository(IndustryProjectCourierContract::class)->findBy(['project' => $this->ishtarBatch->getId()]);

        return array_map(
            static fn (IndustryProjectCourierContract $link): array => [$link->getContractId(), $link->getCharacterId()],
            $links,
        );
    }

    private function linkContractDirectly(int $contractId): void
    {
        $this->em->persist((new IndustryProjectCourierContract())
            ->setProject($this->ishtarBatch)
            ->setContractId($contractId)
            ->setCharacterId($this->ownerEveCharacterId()));
        $this->em->flush();
    }

    private function purchaseOn(IndustryProjectBomLine $line, int $quantity, float $totalPrice, ?int $locationId = self::JITA_STATION): void
    {
        $purchase = (new IndustryProjectPurchase())
            ->setTypeId($line->getTypeId())
            ->setQuantity($quantity)
            ->setUnitPrice($totalPrice / $quantity)
            ->setTotalPrice($totalPrice)
            ->setSource(null === $locationId ? 'manual' : 'esi_wallet');
        if (null !== $locationId) {
            $transaction = (new CachedWalletTransaction())
                ->setCharacter($this->owner->getMainCharacter())
                ->setTransactionId($this->nextTransactionId++)
                ->setTypeId($line->getTypeId())
                ->setQuantity($quantity)
                ->setUnitPrice($totalPrice / $quantity)
                ->setIsBuy(true)
                ->setLocationId($locationId)
                ->setDate(new \DateTimeImmutable('-1 hour'));
            $this->em->persist($transaction);
            $purchase->setTransaction($transaction);
        }
        $line->addPurchase($purchase);
    }

    private function contract(int $contractId, string $type, string $status, string $issuedAt, float $volume, float $reward, float $collateral): array
    {
        return [
            'contract_id' => $contractId,
            'type' => $type,
            'status' => $status,
            'date_issued' => (new \DateTimeImmutable($issuedAt))->format('Y-m-d\TH:i:sP'),
            'volume' => $volume,
            'reward' => $reward,
            'collateral' => $collateral,
            'start_location_id' => self::JITA_STATION,
            'end_location_id' => self::WORKSHOP_STRUCTURE,
        ];
    }

    private function giveTheOwnerPilotAToken(): void
    {
        $this->owner->getMainCharacter()->setEveToken((new EveToken())
            ->setAccessToken('access-owner')
            ->setRefreshTokenEncrypted('refresh-owner')
            ->setAccessTokenExpiresAt(new \DateTimeImmutable('+1 hour'))
            ->setScopes(['esi-contracts.read_character_contracts.v1']));
    }

    private function replaceEsi(): void
    {
        $this->esiClient = $this->createStub(EsiClient::class);
        $this->esiClient->method('getPaginatedWithCache')->willReturnCallback(function (string $endpoint): array {
            preg_match('#^/characters/(\d+)/contracts/#', $endpoint, $matches);

            return $this->contractsByEveCharacterId[(int) ($matches[1] ?? 0)] ?? [];
        });
        $tokenManager = $this->createStub(TokenManager::class);
        $tokenManager->method('getValidAccessToken')->willReturn('access-token');
        self::getContainer()->set(EsiClient::class, $this->esiClient);
        self::getContainer()->set(TokenManager::class, $tokenManager);
    }

    private function seedVolumesRouteAndFavoriteSystem(): void
    {
        $category = (new InvCategory())->setCategoryId(self::CATEGORY_ID)->setCategoryName('Material');
        $group = (new InvGroup())->setGroupId(self::GROUP_ID)->setGroupName('Mineral')->setCategory($category);
        $region = (new MapRegion())->setRegionId(self::REGION_ID)->setRegionName('The Forge');
        $constellation = (new MapConstellation())->setConstellationId(self::CONSTELLATION_ID)->setConstellationName('Kimotoro')->setRegion($region);
        foreach ([$category, $group, $region, $constellation] as $staticRow) {
            $this->em->persist($staticRow);
        }
        $this->em->persist((new InvType())->setTypeId(self::TRITANIUM_TYPE_ID)->setTypeName('Tritanium')->setGroup($group)->setVolume(self::TRITANIUM_VOLUME));
        $this->em->persist((new InvType())->setTypeId(self::NOCXIUM_TYPE_ID)->setTypeName('Nocxium')->setGroup($group)->setVolume(self::NOCXIUM_VOLUME));
        $this->em->persist((new InvType())->setTypeId(self::MORPHITE_TYPE_ID)->setTypeName('Morphite')->setGroup($group)->setVolume(self::MORPHITE_VOLUME));
        $solarSystems = [];
        foreach ([self::JITA_SYSTEM_ID => 'Jita', self::PERIMETER_SYSTEM_ID => 'Perimeter', self::URLEN_SYSTEM_ID => 'Urlen', self::AMARR_SYSTEM_ID => 'Amarr', self::HUB_SYSTEM_ID => 'C-J6MT'] as $solarSystemId => $name) {
            $solarSystems[$solarSystemId] = (new MapSolarSystem())->setSolarSystemId($solarSystemId)->setSolarSystemName($name)->setConstellation($constellation)->setRegionId(self::REGION_ID);
            $this->em->persist($solarSystems[$solarSystemId]);
        }
        foreach ([self::JITA_STATION => [self::JITA_SYSTEM_ID, 'Jita IV - Moon 4'], self::AMARR_STATION => [self::AMARR_SYSTEM_ID, 'Amarr VIII (Oris)']] as $stationId => [$solarSystemId, $stationName]) {
            $this->em->persist((new StaStation())
                ->setStationId($stationId)
                ->setStationName($stationName)
                ->setSolarSystem($solarSystems[$solarSystemId])
                ->setConstellationId(self::CONSTELLATION_ID)
                ->setRegionId(self::REGION_ID));
        }
        foreach ([[self::JITA_SYSTEM_ID, self::URLEN_SYSTEM_ID], [self::URLEN_SYSTEM_ID, self::PERIMETER_SYSTEM_ID], [self::AMARR_SYSTEM_ID, self::PERIMETER_SYSTEM_ID], [self::PERIMETER_SYSTEM_ID, self::HUB_SYSTEM_ID]] as [$from, $to]) {
            $this->em->persist((new MapSolarSystemJump())
                ->setFromSolarSystemId($from)
                ->setToSolarSystemId($to)
                ->setFromRegionId(self::REGION_ID)
                ->setFromConstellationId(self::CONSTELLATION_ID)
                ->setToRegionId(self::REGION_ID)
                ->setToConstellationId(self::CONSTELLATION_ID));
        }
        $this->em->persist((new IndustryUserSettings())->setUser($this->owner)->setFavoriteManufacturingSystemId(self::PERIMETER_SYSTEM_ID)->setCourierHubSolarSystemId(self::HUB_SYSTEM_ID));
    }
}
