<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Intel;

use App\Entity\Character;
use App\Entity\Notification;
use App\Entity\Sde\MapConstellation;
use App\Entity\Sde\MapRegion;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\User;
use App\Entity\UserNotificationPreference;
use App\Service\Mercure\MercurePublisherService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mercure\HubInterface;

#[Group('issue-2208')]
final class IntelAlertApiTest extends WebTestCase
{
    private const string ENDPOINT = '/api/intel/alerts';
    private const int REGION_ID = 10_220_801;
    private const int CONSTELLATION_ID = 20_220_801;
    private const int K7_MDS = 31_220_801;
    private const int UNKNOWN_SYSTEM = 31_220_999;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private int $nextEveCharacterId = 2_122_080_001;

    protected function setUp(): void
    {
        $this->bootClient();
        $this->seedSolarSystem();
    }

    public function testAnonymousRequestsAreRefused(): void
    {
        $this->post(null, $this->body());

        self::assertResponseStatusCodeSame(401);
    }

    public function testAPilotWhoDidNotOptInGetsNothing(): void
    {
        $user = $this->persistPilot();

        $this->post($user, $this->body());

        self::assertResponseIsSuccessful();
        self::assertFalse($this->responseJson()['sent']);
        self::assertSame(0, $this->intelNotificationCountOf($user));
    }

    public function testAnOptedInPilotGetsOneNotificationAndTheSameSystemAgainWithinTheWindowGetsNone(): void
    {
        $user = $this->persistPilot();
        $this->optIn($user);

        $this->post($user, $this->body());
        self::assertResponseIsSuccessful();
        self::assertTrue($this->responseJson()['sent']);

        $this->post($user, $this->body());
        self::assertResponseIsSuccessful();
        self::assertFalse($this->responseJson()['sent']);

        self::assertSame(1, $this->intelNotificationCountOf($user));
    }

    public function testAPilotWhoTurnedTheCategoryOffGetsNothing(): void
    {
        $user = $this->persistPilot();
        $this->optIn($user, enabled: false);

        $this->post($user, $this->body());

        self::assertResponseIsSuccessful();
        self::assertFalse($this->responseJson()['sent']);
        self::assertSame(0, $this->intelNotificationCountOf($user));
    }

    public function testAnUnknownSolarSystemIsRefused(): void
    {
        $user = $this->persistPilot();
        $this->optIn($user);

        $this->post($user, $this->body(['solarSystemId' => self::UNKNOWN_SYSTEM]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->intelNotificationCountOf($user));
    }

    public function testABodyWithoutASolarSystemIsRefused(): void
    {
        $user = $this->persistPilot();
        $this->optIn($user);

        $this->post($user, ['channel' => 'Fleet intel']);

        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function body(array $overrides = []): array
    {
        return [...['solarSystemId' => self::K7_MDS, 'hostileCount' => 3, 'channel' => 'Fleet intel'], ...$overrides];
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(?User $user, array $body): void
    {
        $userId = $user?->getId();
        $this->bootClient();
        if (null !== $userId) {
            $this->client->loginUser($this->em->find(User::class, $userId), 'api');
        }
        $this->client->request(
            'POST',
            self::ENDPOINT,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode($body, JSON_THROW_ON_ERROR),
        );
    }

    private function bootClient(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $hub = $this->createStub(HubInterface::class);
        $hub->method('publish')->willReturn('urn:uuid:published');
        self::getContainer()->set(MercurePublisherService::class, new MercurePublisherService($hub, new NullLogger()));
    }

    /**
     * @return array<string, mixed>
     */
    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function persistPilot(): User
    {
        $user = new User();
        $this->em->persist($user);
        $character = (new Character())
            ->setEveCharacterId($this->nextEveCharacterId++)
            ->setName('Ilsa Verhoeven')
            ->setCorporationId(98_220_801)
            ->setCorporationName('Verhoeven Deep Core');
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($character);
        $this->em->flush();

        return $user;
    }

    private function optIn(User $user, bool $enabled = true): void
    {
        $this->em->persist((new UserNotificationPreference())->setUser($user)->setCategory(Notification::CATEGORY_INTEL)->setEnabled($enabled));
        $this->em->flush();
    }

    private function intelNotificationCountOf(User $user): int
    {
        return $this->em->getRepository(Notification::class)->count(['user' => $user, 'category' => Notification::CATEGORY_INTEL]);
    }

    private function seedSolarSystem(): void
    {
        $region = (new MapRegion())->setRegionId(self::REGION_ID)->setRegionName('Placid Reach');
        $constellation = (new MapConstellation())->setConstellationId(self::CONSTELLATION_ID)->setConstellationName('Quiet Marches')->setRegion($region);
        $this->em->persist($region);
        $this->em->persist($constellation);
        $this->em->persist((new MapSolarSystem())
            ->setSolarSystemId(self::K7_MDS)
            ->setSolarSystemName('K7-MDS')
            ->setConstellation($constellation)
            ->setRegionId(self::REGION_ID));
        $this->em->flush();
    }
}
