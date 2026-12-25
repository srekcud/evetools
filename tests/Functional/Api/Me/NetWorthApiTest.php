<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Me;

use App\Entity\CachedAsset;
use App\Entity\CachedCharacterBuyOrder;
use App\Entity\CachedCharacterOrder;
use App\Entity\Character;
use App\Entity\User;
use App\Service\JitaMarketService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1702')]
final class NetWorthApiTest extends WebTestCase
{
    private const int JITA_STATION_ID = 60_003_760;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int MEXALLON_TYPE_ID = 36;
    private const float TRITANIUM_JITA_SELL_PRICE = 7.5;
    private const float PYERITE_JITA_SELL_PRICE = 12.0;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private int $nextItemId = 9_117_020_000;
    private int $nextOrderId = 7_117_020_000;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $jitaMarket = $this->createStub(JitaMarketService::class);
        $jitaMarket->method('getPrices')->willReturnCallback(static function (array $typeIds): array {
            $knownPrices = [self::TRITANIUM_TYPE_ID => self::TRITANIUM_JITA_SELL_PRICE, self::PYERITE_TYPE_ID => self::PYERITE_JITA_SELL_PRICE];

            return array_combine($typeIds, array_map(static fn (int $typeId): ?float => $knownPrices[$typeId] ?? null, $typeIds));
        });
        self::getContainer()->set(JitaMarketService::class, $jitaMarket);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testNetWorthRequiresAuthentication(): void
    {
        $this->client->request('GET', '/api/me/net-worth', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testResponseCarriesTheSevenFiguresOfTheUserCharacters(): void
    {
        $ilyra = $this->persistCharacter('Ilyra Castell', 2_117_020_101);
        $doran = $this->persistCharacter('Doran Vex', 2_117_020_102);
        $user = $this->persistUser($ilyra, $doran);
        $this->persistAsset($ilyra, self::TRITANIUM_TYPE_ID, 3);
        $this->persistAsset($ilyra, self::PYERITE_TYPE_ID, 2);
        $this->persistAsset($ilyra, self::MEXALLON_TYPE_ID, 7);
        $this->persistSellOrder($ilyra, price: 100.0, volumeRemain: 10, volumeTotal: 25);
        $this->persistSellOrder($doran, price: 50.5, volumeRemain: 4, volumeTotal: 4);
        $this->persistSellOrder($doran, price: 900.0, volumeRemain: 0, volumeTotal: 6);
        $this->persistBuyOrder($ilyra, price: 20.0, volumeRemain: 5, volumeTotal: 8);
        $this->em->flush();

        $body = $this->fetch($user);

        foreach (['characterCount', 'inventoryCharactersSynced', 'inventoryCharactersNeverSynced', 'inventoryValue', 'inventoryUnpricedTypeCount', 'sellOrdersValue', 'buyOrdersValue'] as $field) {
            self::assertArrayHasKey($field, $body);
        }
        self::assertSame(2, $body['characterCount']);
        self::assertSame(1, $body['inventoryCharactersSynced']);
        self::assertSame(1, $body['inventoryCharactersNeverSynced']);
        self::assertSame(46.5, $body['inventoryValue']);
        self::assertSame(1, $body['inventoryUnpricedTypeCount']);
        self::assertSame(1202.0, $body['sellOrdersValue']);
        self::assertSame(100.0, $body['buyOrdersValue']);
    }

    public function testTheSameTypeHeldByTwoCharactersIsAggregatedBeforeItIsValued(): void
    {
        $ilyra = $this->persistCharacter('Ilyra Castell', 2_117_020_101);
        $doran = $this->persistCharacter('Doran Vex', 2_117_020_102);
        $user = $this->persistUser($ilyra, $doran);
        $this->persistAsset($ilyra, self::TRITANIUM_TYPE_ID, 3);
        $this->persistAsset($doran, self::TRITANIUM_TYPE_ID, 2);
        $this->em->flush();

        $body = $this->fetch($user);

        self::assertSame(37.5, $body['inventoryValue']);
        self::assertSame(2, $body['inventoryCharactersSynced']);
        self::assertSame(0, $body['inventoryCharactersNeverSynced']);
        self::assertSame(0, $body['inventoryUnpricedTypeCount']);
    }

    public function testAnotherUsersAssetsAndOrdersAndCorporationAssetsAreNotCounted(): void
    {
        $ilyra = $this->persistCharacter('Ilyra Castell', 2_117_020_101);
        $user = $this->persistUser($ilyra);
        $this->persistAsset($ilyra, self::TRITANIUM_TYPE_ID, 3);
        $this->persistAsset($ilyra, self::PYERITE_TYPE_ID, 1000, isCorporationAsset: true);
        $this->persistSellOrder($ilyra, price: 100.0, volumeRemain: 10, volumeTotal: 10);
        $this->persistBuyOrder($ilyra, price: 20.0, volumeRemain: 5, volumeTotal: 5);
        $brann = $this->persistCharacter('Brann Skye', 2_117_020_201);
        $this->persistUser($brann);
        $this->persistAsset($brann, self::TRITANIUM_TYPE_ID, 1000);
        $this->persistAsset($brann, self::MEXALLON_TYPE_ID, 50);
        $this->persistSellOrder($brann, price: 999.0, volumeRemain: 10, volumeTotal: 10);
        $this->persistBuyOrder($brann, price: 888.0, volumeRemain: 10, volumeTotal: 10);
        $this->em->flush();

        $body = $this->fetch($user);

        self::assertSame(1, $body['characterCount']);
        self::assertSame(22.5, $body['inventoryValue']);
        self::assertSame(0, $body['inventoryUnpricedTypeCount']);
        self::assertSame(1000.0, $body['sellOrdersValue']);
        self::assertSame(100.0, $body['buyOrdersValue']);
    }

    public function testAUserWithoutAnyDataGetsZeroFiguresAndNoNullAmount(): void
    {
        $ilyra = $this->persistCharacter('Ilyra Castell', 2_117_020_101);
        $user = $this->persistUser($ilyra);
        $this->em->flush();

        $body = $this->fetch($user);

        self::assertSame(1, $body['characterCount']);
        self::assertSame(0, $body['inventoryCharactersSynced']);
        self::assertSame(1, $body['inventoryCharactersNeverSynced']);
        self::assertSame(0.0, $body['inventoryValue']);
        self::assertSame(0, $body['inventoryUnpricedTypeCount']);
        self::assertSame(0.0, $body['sellOrdersValue']);
        self::assertSame(0.0, $body['buyOrdersValue']);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(User $user): array
    {
        $this->client->loginUser($user, 'api');
        $this->client->request('GET', '/api/me/net-worth', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(200);

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function persistCharacter(string $name, int $eveCharacterId): Character
    {
        $character = (new Character())
            ->setEveCharacterId($eveCharacterId)
            ->setName($name)
            ->setCorporationId(98_117_020)
            ->setCorporationName('Castell Freight Union');
        $this->em->persist($character);

        return $character;
    }

    private function persistUser(Character ...$characters): User
    {
        $user = new User();
        foreach ($characters as $character) {
            $user->addCharacter($character);
        }
        $user->setMainCharacter($characters[0]);
        $this->em->persist($user);

        return $user;
    }

    private function persistAsset(Character $character, int $typeId, int $quantity, bool $isCorporationAsset = false): void
    {
        $this->em->persist(
            (new CachedAsset())
                ->setItemId(++$this->nextItemId)
                ->setTypeId($typeId)
                ->setTypeName('Type ' . $typeId)
                ->setQuantity($quantity)
                ->setLocationId(self::JITA_STATION_ID)
                ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
                ->setLocationType('station')
                ->setLocationFlag('Hangar')
                ->setCharacter($character)
                ->setIsCorporationAsset($isCorporationAsset),
        );
    }

    private function persistSellOrder(Character $character, float $price, int $volumeRemain, int $volumeTotal): void
    {
        $this->em->persist(
            (new CachedCharacterOrder())
                ->setCharacter($character)
                ->setOrderId(++$this->nextOrderId)
                ->setTypeId(self::TRITANIUM_TYPE_ID)
                ->setLocationId(self::JITA_STATION_ID)
                ->setPrice($price)
                ->setVolumeRemain($volumeRemain)
                ->setVolumeTotal($volumeTotal)
                ->setIssuedAt(new \DateTimeImmutable('2026-12-20 08:00:00'))
                ->setSyncedAt(new \DateTimeImmutable('2026-12-24 08:00:00')),
        );
    }

    private function persistBuyOrder(Character $character, float $price, int $volumeRemain, int $volumeTotal): void
    {
        $this->em->persist(
            (new CachedCharacterBuyOrder())
                ->setCharacter($character)
                ->setOrderId(++$this->nextOrderId)
                ->setTypeId(self::PYERITE_TYPE_ID)
                ->setLocationId(self::JITA_STATION_ID)
                ->setPrice($price)
                ->setVolumeRemain($volumeRemain)
                ->setVolumeTotal($volumeTotal)
                ->setIssuedAt(new \DateTimeImmutable('2026-12-20 08:00:00'))
                ->setSyncedAt(new \DateTimeImmutable('2026-12-24 08:00:00')),
        );
    }
}
