<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\CachedAsset;
use App\Entity\Character;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2198')]
final class PersonalStockStationsApiTest extends WebTestCase
{
    private const string PATH = '/api/industry/settings/personal-stock-stations';
    private const int JITA_STATION_ID = 60_003_760;
    private const int EMPTIED_STATION_ID = 60_005_686;
    private const string JITA_STATION_NAME = 'Jita IV - Moon 4 - Caldari Navy Assembly Plant';
    private const int TRITANIUM_TYPE_ID = 34;
    private const int TRITANIUM_STACK_ITEM_ID = 1_142_198_000_001;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $pilot;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $character = (new Character())
            ->setEveCharacterId(random_int(2_142_000_000, 2_145_000_000))
            ->setName('Aria Solberg')
            ->setCorporationId(98_142_198)
            ->setCorporationName('Solberg Industries');
        $this->pilot = new User();
        $this->pilot->addCharacter($character);
        $this->pilot->setMainCharacter($character);
        $this->em->persist($this->pilot);
        $this->em->persist($character);
        $this->em->persist(
            (new CachedAsset())
                ->setItemId(self::TRITANIUM_STACK_ITEM_ID)
                ->setTypeId(self::TRITANIUM_TYPE_ID)
                ->setTypeName('Tritanium')
                ->setQuantity(100)
                ->setLocationId(self::JITA_STATION_ID)
                ->setLocationName(self::JITA_STATION_NAME)
                ->setSolarSystemName('Jita')
                ->setLocationType('station')
                ->setLocationFlag('Hangar')
                ->setCharacter($character)
                ->setIsCorporationAsset(false),
        );
        $this->em->flush();
    }

    public function testTheStationsRequireAuthentication(): void
    {
        $this->client->request('GET', self::PATH, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testAUserReadsTheChoicesThenSavesStationsAndReadsThemBackWithAnUnnamedChoice(): void
    {
        $this->request('GET');
        self::assertResponseIsSuccessful();
        self::assertSame(
            [[], [['locationId' => self::JITA_STATION_ID, 'locationName' => self::JITA_STATION_NAME, 'systemName' => 'Jita']]],
            [$this->responseJson()['locationIds'], $this->responseJson()['choices']],
        );

        $this->request('PATCH', ['locationIds' => [self::EMPTIED_STATION_ID, self::JITA_STATION_ID]]);
        self::assertResponseIsSuccessful();
        $saved = $this->responseJson();
        self::assertSame([self::EMPTIED_STATION_ID, self::JITA_STATION_ID], $saved['locationIds']);
        self::assertCount(2, $saved['choices']);
        self::assertSame(self::JITA_STATION_ID, $saved['choices'][0]['locationId']);
        self::assertSame(self::EMPTIED_STATION_ID, $saved['choices'][1]['locationId']);
        self::assertArrayHasKey('locationName', $saved['choices'][1]);
        self::assertNull($saved['choices'][1]['locationName']);
        self::assertArrayHasKey('systemName', $saved['choices'][1]);
        self::assertNull($saved['choices'][1]['systemName']);

        $this->request('GET');
        self::assertSame($saved, $this->responseJson());

        $this->request('PATCH', []);
        self::assertResponseStatusCodeSame(422);

        $this->request('PATCH', ['locationIds' => [self::JITA_STATION_ID, self::JITA_STATION_ID]]);
        self::assertResponseStatusCodeSame(422);

        $this->request('PATCH', ['locationIds' => []]);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->responseJson()['locationIds']);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function request(string $method, ?array $body = null): void
    {
        $this->client->getKernel()->boot();
        $this->client->loginUser($this->em->find(User::class, $this->pilot->getId()), 'api');
        $this->client->request(
            $method,
            self::PATH,
            server: ['CONTENT_TYPE' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: null === $body ? null : json_encode([] === $body ? new \stdClass() : $body, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
