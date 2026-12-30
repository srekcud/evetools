<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\CachedAsset;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\CorpAssetVisibility;
use App\Entity\EveToken;
use App\Entity\OwnedBlueprint;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Message\SyncUserBlueprints;
use App\Service\ESI\EsiClient;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

#[Group('issue-357')]
final class BlueprintLibraryApiTest extends WebTestCase
{
    private const string PERSONAL_SCOPE = 'esi-characters.read_blueprints.v1';
    private const string CORPORATION_SCOPE = 'esi-corporations.read_blueprints.v1';
    private const string ROLES_SCOPE = 'esi-characters.read_corporation_roles.v1';
    private const int CORPORATION_ID = 98_357_301;
    private const string CORPORATION_NAME = 'Solberg Industries';
    private const int OTHER_CORPORATION_ID = 98_357_302;
    private const int CATEGORY_ID = 357;
    private const int GROUP_ID = 357_001;
    private const int DRAKE_BLUEPRINT = 357_101;
    private const int HAMMERHEAD_II_BLUEPRINT = 357_102;
    private const int HURRICANE_BLUEPRINT = 357_103;
    private const int VEXOR_BLUEPRINT = 357_104;
    private const int RIFTER_BLUEPRINT = 357_105;
    private const int DRAKE_LOCATION_ID = 60_003_760;
    private const int CORPORATION_HANGAR_ID = 1_040_000_000_357;
    private const int LARGE_LIBRARY_SIZE = 1_250;
    private const int PAYLOAD_BUDGET_BYTES = 300_000;

    private static int $nextEveCharacterId = 2_113_357_301;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->seedTypeNames();
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturn(['roles' => ['Director']]);
        self::getContainer()->set(EsiClient::class, $esiClient);
    }

    public function testReadsThePersonalBlueprintsAndTheCorporationBlueprintsOfTheVisibleDivisionsOnly(): void
    {
        $aria = $this->persistPilot('Aria Solberg', self::CORPORATION_ID, [self::PERSONAL_SCOPE, self::CORPORATION_SCOPE, self::ROLES_SCOPE]);
        $other = $this->persistPilot('Corin Vale', self::OTHER_CORPORATION_ID, [self::PERSONAL_SCOPE]);
        $this->em->persist((new CorpAssetVisibility())->setCorporationId(self::CORPORATION_ID)->setVisibleDivisions([3])->setShareBlueprintsOfHiddenDivisions(false)->setConfiguredBy($aria));
        $this->persistPersonalBlueprint($aria, 1_001, self::DRAKE_BLUEPRINT, -1, -1, 10, 20);
        $this->persistPersonalBlueprint($other, 1_002, self::VEXOR_BLUEPRINT, -1, -1, 4, 8);
        $this->persistCorporationBlueprint(self::CORPORATION_ID, 1_003, self::HAMMERHEAD_II_BLUEPRINT, -2, 50, 2, 4, 3);
        $this->persistCorporationBlueprint(self::CORPORATION_ID, 1_004, self::HURRICANE_BLUEPRINT, -2, 30, 6, 12, 5);
        $this->persistCorporationBlueprint(self::OTHER_CORPORATION_ID, 1_005, self::RIFTER_BLUEPRINT, -1, -1, 8, 16, 3);
        $this->persistCorporationHangarAsset(self::CORPORATION_ID, 1_006, 3, 'Blueprint Vault');
        $this->em->flush();

        $this->client->loginUser($aria, 'api');
        $this->request('GET', '/api/industry/blueprints');

        self::assertResponseStatusCodeSame(200);
        $library = $this->responseJson();
        self::assertSame('known', $library['corporationState']);
        self::assertSame(
            [
                [
                    'count' => 1,
                    'divisionName' => null,
                    'divisionNumber' => null,
                    'kind' => 'bpo',
                    'locationId' => self::DRAKE_LOCATION_ID,
                    'me' => 10,
                    'name' => 'Drake Blueprint',
                    'ownerName' => 'Aria Solberg',
                    'productName' => null,
                    'productTypeId' => null,
                    'runs' => null,
                    'scope' => 'personal',
                    'te' => 20,
                    'typeId' => self::DRAKE_BLUEPRINT,
                    'usedByRunningJob' => false,
                ],
                [
                    'count' => 1,
                    'divisionName' => 'Blueprint Vault',
                    'divisionNumber' => 3,
                    'kind' => 'bpc',
                    'locationId' => self::CORPORATION_HANGAR_ID,
                    'me' => 2,
                    'name' => 'Hammerhead II Blueprint',
                    'ownerName' => self::CORPORATION_NAME,
                    'productName' => null,
                    'productTypeId' => null,
                    'runs' => 50,
                    'scope' => 'corporation',
                    'te' => 4,
                    'typeId' => self::HAMMERHEAD_II_BLUEPRINT,
                    'usedByRunningJob' => false,
                ],
            ],
            array_map(static function (array $row): array {
                ksort($row);

                return $row;
            }, $library['blueprints']),
        );
    }

    #[Group('issue-411')]
    public function testFlagsOnlyTheBlueprintsHeldByAJobInProgress(): void
    {
        $aria = $this->persistPilot('Aria Solberg', self::CORPORATION_ID, [self::PERSONAL_SCOPE, self::CORPORATION_SCOPE, self::ROLES_SCOPE]);
        $this->em->persist((new CorpAssetVisibility())->setCorporationId(self::CORPORATION_ID)->setVisibleDivisions([3])->setConfiguredBy($aria));
        $this->persistPersonalBlueprint($aria, 1_001, self::DRAKE_BLUEPRINT, -1, -1, 10, 20);
        $this->persistPersonalBlueprint($aria, 1_002, self::VEXOR_BLUEPRINT, -1, -1, 4, 8);
        $this->persistCorporationBlueprint(self::CORPORATION_ID, 1_003, self::HAMMERHEAD_II_BLUEPRINT, -2, 50, 2, 4, 3);
        $this->persistJobOn($aria->getMainCharacter(), 9_001, 1_001, CachedIndustryJob::STATUS_ACTIVE);
        $this->persistJobOn($aria->getMainCharacter(), 9_002, 1_002, CachedIndustryJob::STATUS_DELIVERED);
        $this->persistJobOn($aria->getMainCharacter(), 9_003, 1_003, CachedIndustryJob::STATUS_READY);
        $this->em->flush();

        $this->client->loginUser($aria, 'api');
        $this->request('GET', '/api/industry/blueprints');

        self::assertResponseStatusCodeSame(200);
        $flagsByType = [];
        foreach ($this->responseJson()['blueprints'] as $row) {
            $flagsByType[$row['typeId']] = $row['usedByRunningJob'];
        }
        self::assertSame(
            [
                self::DRAKE_BLUEPRINT => true,
                self::HAMMERHEAD_II_BLUEPRINT => true,
                self::VEXOR_BLUEPRINT => false,
            ],
            $flagsByType,
        );
    }

    public function testServesOnlyThePersonalBlueprintsWhenNoCharacterOfTheCorporationHasTheCorporationScope(): void
    {
        $aria = $this->persistPilot('Aria Solberg', self::CORPORATION_ID, [self::PERSONAL_SCOPE]);
        $this->em->persist((new CorpAssetVisibility())->setCorporationId(self::CORPORATION_ID)->setVisibleDivisions([3])->setConfiguredBy($aria));
        $this->persistPersonalBlueprint($aria, 2_001, self::DRAKE_BLUEPRINT, -1, -1, 10, 20);
        $this->persistCorporationBlueprint(self::CORPORATION_ID, 2_002, self::HAMMERHEAD_II_BLUEPRINT, -2, 50, 2, 4, 3);
        $this->em->flush();

        $this->client->loginUser($aria, 'api');
        $this->request('GET', '/api/industry/blueprints');

        self::assertResponseStatusCodeSame(200);
        $library = $this->responseJson();
        self::assertSame('no_director', $library['corporationState']);
        self::assertSame([self::DRAKE_BLUEPRINT], array_column($library['blueprints'], 'typeId'));
    }

    #[Group('issue-2073')]
    public function testServesOnePageOfAHundredBlueprintsUnderThePayloadBudgetWithTheTotalAndTheKindCounts(): void
    {
        $aria = $this->persistPilot('Aria Solberg', self::CORPORATION_ID, [self::PERSONAL_SCOPE]);
        foreach (range(1, self::LARGE_LIBRARY_SIZE) as $index) {
            $this->persistPersonalBlueprint($aria, 10_000 + $index, self::DRAKE_BLUEPRINT, -1, -1, 10, 20);
        }
        $this->em->flush();

        $this->client->loginUser($aria, 'api');
        $this->request('GET', '/api/industry/blueprints?page=2');

        self::assertResponseStatusCodeSame(200);
        $library = $this->responseJson();
        self::assertCount(100, $library['blueprints']);
        self::assertSame(self::LARGE_LIBRARY_SIZE, $library['total']);
        self::assertSame(2, $library['page']);
        self::assertSame(100, $library['pageSize']);
        self::assertSame((int) ceil(self::LARGE_LIBRARY_SIZE / 100), $library['pageCount']);
        self::assertSame(['bpo' => self::LARGE_LIBRARY_SIZE, 'bpc' => 0, 'bpr' => 0], $library['countByKind']);
        self::assertLessThan(self::PAYLOAD_BUDGET_BYTES, strlen((string) $this->client->getResponse()->getContent()));
    }

    /** @param list<int> $expectedTypeIds */
    #[Group('issue-2073')]
    #[DataProvider('filteredQueries')]
    public function testFiltersTheLibraryFromTheQueryString(string $query, array $expectedTypeIds): void
    {
        $aria = $this->persistPilot('Aria Solberg', self::CORPORATION_ID, [self::PERSONAL_SCOPE, self::CORPORATION_SCOPE, self::ROLES_SCOPE]);
        $this->em->persist((new CorpAssetVisibility())->setCorporationId(self::CORPORATION_ID)->setVisibleDivisions([3])->setConfiguredBy($aria));
        $this->persistPersonalBlueprint($aria, 3_001, self::DRAKE_BLUEPRINT, -1, -1, 10, 20);
        $this->persistPersonalBlueprint($aria, 3_002, self::VEXOR_BLUEPRINT, -2, 25, 4, 8);
        $this->persistCorporationBlueprint(self::CORPORATION_ID, 3_003, self::HAMMERHEAD_II_BLUEPRINT, -2, 50, 2, 4, 3);
        $this->persistJobOn($aria->getMainCharacter(), 9_101, 3_002, CachedIndustryJob::STATUS_ACTIVE);
        $this->em->flush();

        $this->client->loginUser($aria, 'api');
        $this->request('GET', '/api/industry/blueprints?' . $query);

        self::assertResponseStatusCodeSame(200);
        self::assertSame($expectedTypeIds, array_column($this->responseJson()['blueprints'], 'typeId'));
    }

    /** @return iterable<string, array{string, list<int>}> */
    public static function filteredQueries(): iterable
    {
        yield 'personal scope' => ['scope=personal', [self::DRAKE_BLUEPRINT, self::VEXOR_BLUEPRINT]];
        yield 'corporation scope' => ['scope=corporation', [self::HAMMERHEAD_II_BLUEPRINT]];
        yield 'copies' => ['kind[]=bpc', [self::HAMMERHEAD_II_BLUEPRINT, self::VEXOR_BLUEPRINT]];
        yield 'search with surrounding spaces' => ['q=%20drake%20', [self::DRAKE_BLUEPRINT]];
        yield 'running job' => ['usedByRunningJob=1', [self::VEXOR_BLUEPRINT]];
        yield 'single kind given without brackets' => ['kind=bpo&scope=personal', [self::DRAKE_BLUEPRINT]];
        yield 'two kinds' => ['kind[]=bpo&kind[]=bpc&scope=personal', [self::DRAKE_BLUEPRINT, self::VEXOR_BLUEPRINT]];
    }

    #[Group('issue-2073')]
    #[DataProvider('invalidQueries')]
    public function testRejectsAnInvalidQueryString(string $query): void
    {
        $aria = $this->persistPilot('Aria Solberg', self::CORPORATION_ID, [self::PERSONAL_SCOPE]);
        $this->em->flush();
        $this->client->loginUser($aria, 'api');

        $this->request('GET', '/api/industry/blueprints?' . $query);

        self::assertResponseStatusCodeSame(400);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidQueries(): iterable
    {
        yield 'unknown scope' => ['scope=guild'];
        yield 'unknown kind' => ['kind[]=skin'];
        yield 'page zero' => ['page=0'];
        yield 'page not a number' => ['page=next'];
        yield 'product type id not a number' => ['productTypeId[]=drake'];
        yield 'nested kind' => ['kind[][]=bpo'];
        yield 'too many product type ids' => [implode('&', array_map(static fn (int $id): string => 'productTypeId[]=' . $id, range(1, 101)))];
        yield 'search too long' => ['q=' . str_repeat('a', 101)];
    }

    public function testLibraryIsUnauthorizedWithoutAToken(): void
    {
        $this->request('GET', '/api/industry/blueprints');

        self::assertResponseStatusCodeSame(401);
    }

    public function testRefreshQueuesTheBlueprintsSyncOfTheUserAndAnswersPending(): void
    {
        $aria = $this->persistPilot('Aria Solberg', self::CORPORATION_ID, [self::PERSONAL_SCOPE, self::CORPORATION_SCOPE, self::ROLES_SCOPE]);
        $this->em->flush();

        $this->client->loginUser($aria, 'api');
        $this->request('POST', '/api/industry/blueprints/refresh');

        self::assertResponseIsSuccessful();
        self::assertSame('pending', $this->responseJson()['status']);
        $transport = self::getContainer()->get('messenger.transport.async');
        \assert($transport instanceof InMemoryTransport);
        self::assertEquals(
            [new SyncUserBlueprints($aria->getId()->toRfc4122())],
            array_map(static fn ($envelope): object => $envelope->getMessage(), $transport->getSent()),
        );
    }

    private function seedTypeNames(): void
    {
        $category = (new InvCategory())->setCategoryId(self::CATEGORY_ID)->setCategoryName('Test Blueprint');
        $this->em->persist($category);
        $group = (new InvGroup())->setGroupId(self::GROUP_ID)->setGroupName('Test Blueprint Group')->setCategory($category);
        $this->em->persist($group);
        foreach ([
            self::DRAKE_BLUEPRINT => 'Drake Blueprint',
            self::HAMMERHEAD_II_BLUEPRINT => 'Hammerhead II Blueprint',
            self::HURRICANE_BLUEPRINT => 'Hurricane Blueprint',
            self::VEXOR_BLUEPRINT => 'Vexor Blueprint',
            self::RIFTER_BLUEPRINT => 'Rifter Blueprint',
        ] as $typeId => $name) {
            $this->em->persist((new InvType())->setTypeId($typeId)->setTypeName($name)->setGroup($group)->setVolume(0.1));
        }
    }

    private function persistPilot(string $name, int $corporationId, array $scopes): User
    {
        $character = (new Character())
            ->setEveCharacterId(self::$nextEveCharacterId++)
            ->setName($name)
            ->setCorporationId($corporationId)
            ->setCorporationName($corporationId === self::CORPORATION_ID ? self::CORPORATION_NAME : 'Vale Freight');
        $token = (new EveToken())
            ->setAccessToken('access-' . $name)
            ->setRefreshTokenEncrypted('refresh-' . $name)
            ->setAccessTokenExpiresAt(new \DateTimeImmutable('+20 minutes'))
            ->setScopes($scopes);
        $character->setEveToken($token);
        $user = new User();
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($user);
        $this->em->persist($character);
        $this->em->persist($token);

        return $user;
    }

    private function persistJobOn(Character $character, int $jobId, int $blueprintItemId, string $status): void
    {
        $this->em->persist(
            (new CachedIndustryJob())
                ->setCharacter($character)
                ->setJobId($jobId)
                ->setActivityId(1)
                ->setBlueprintTypeId(self::DRAKE_BLUEPRINT)
                ->setBlueprintId($blueprintItemId)
                ->setRuns(1)
                ->setStatus($status)
                ->setStartDate(new \DateTimeImmutable('2026-11-09 10:00:00'))
                ->setEndDate(new \DateTimeImmutable('2026-11-12 10:00:00')),
        );
    }

    private function persistPersonalBlueprint(User $user, int $itemId, int $typeId, int $quantity, int $runs, int $materialEfficiency, int $timeEfficiency): void
    {
        $this->em->persist(
            (new OwnedBlueprint())
                ->setItemId($itemId)
                ->setTypeId($typeId)
                ->setLocationId(self::DRAKE_LOCATION_ID)
                ->setLocationFlag('Hangar')
                ->setQuantity($quantity)
                ->setRuns($runs)
                ->setMaterialEfficiency($materialEfficiency)
                ->setTimeEfficiency($timeEfficiency)
                ->setCharacter($user->getMainCharacter())
                ->setSyncedAt(new \DateTimeImmutable('2026-11-07 02:00:00')),
        );
    }

    private function persistCorporationBlueprint(int $corporationId, int $itemId, int $typeId, int $quantity, int $runs, int $materialEfficiency, int $timeEfficiency, int $divisionNumber): void
    {
        $this->em->persist(
            (new OwnedBlueprint())
                ->setItemId($itemId)
                ->setTypeId($typeId)
                ->setLocationId(self::CORPORATION_HANGAR_ID)
                ->setLocationFlag('CorpSAG' . $divisionNumber)
                ->setQuantity($quantity)
                ->setRuns($runs)
                ->setMaterialEfficiency($materialEfficiency)
                ->setTimeEfficiency($timeEfficiency)
                ->setCorporationId($corporationId)
                ->setDivisionNumber($divisionNumber)
                ->setSyncedAt(new \DateTimeImmutable('2026-11-07 02:00:00')),
        );
    }

    private function persistCorporationHangarAsset(int $corporationId, int $itemId, int $divisionNumber, string $divisionName): void
    {
        $this->em->persist(
            (new CachedAsset())
                ->setItemId($itemId)
                ->setTypeId(self::HAMMERHEAD_II_BLUEPRINT)
                ->setQuantity(1)
                ->setLocationId(self::CORPORATION_HANGAR_ID)
                ->setLocationName('Corporation Hangar')
                ->setLocationType('structure')
                ->setLocationFlag('CorpSAG' . $divisionNumber)
                ->setDivisionName($divisionName)
                ->setCorporationId($corporationId)
                ->setIsCorporationAsset(true),
        );
    }

    private function request(string $method, string $uri): void
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ]);
    }

    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
