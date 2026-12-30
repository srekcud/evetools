<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Admin;

use App\Entity\Character;
use App\Entity\User;
use App\Service\Profiler\ExpiringProfilerStorage;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;

#[Group('issue-2059')]
final class AdminProfilingApiTest extends WebTestCase
{
    private const int ADMIN_EVE_CHARACTER_ID = 2_105_904_001;
    private const int OTHER_EVE_CHARACTER_ID = 2_105_904_002;
    private const int ONE_HOUR = 3_600;
    private const int MORE_THAN_ONE_DAY = 90_000;
    private const string EXPIRED_TOKEN = 'e1e1e1';
    private const string RECENT_TOKEN = 'a2a2a2';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $_ENV['ADMIN_CHARACTER_IDS'] = $_SERVER['ADMIN_CHARACTER_IDS'] = (string) self::ADMIN_EVE_CHARACTER_ID;
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        $_ENV['ADMIN_CHARACTER_IDS'] = $_SERVER['ADMIN_CHARACTER_IDS'] = '';
        $this->storage()->purge();
        parent::tearDown();
    }

    public function testAnAdminAskingForItIsProfiled(): void
    {
        $this->signInAs($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID));

        $this->get('/api/me?_profile=1');

        self::assertResponseIsSuccessful();
        self::assertResponseHasHeader('X-Debug-Token');
        self::assertInstanceOf(Profile::class, $this->storage()->read($this->debugToken()));
    }

    public function testAnAdminWithoutTheParameterIsNotProfiled(): void
    {
        $this->signInAs($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID));

        $this->get('/api/me');

        self::assertResponseIsSuccessful();
        self::assertResponseNotHasHeader('X-Debug-Token');
        self::assertResponseNotHasHeader('X-Debug-Token-Link');
    }

    public function testAnAdminSwitchingTheParameterOffIsNotProfiled(): void
    {
        $this->signInAs($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID));

        $this->get('/api/me?_profile=0');

        self::assertResponseNotHasHeader('X-Debug-Token');
    }

    public function testAUserWhoIsNotAdminIsNeverProfiled(): void
    {
        $this->signInAs($this->persistedUser(self::OTHER_EVE_CHARACTER_ID));

        $this->get('/api/me?_profile=1');

        self::assertResponseIsSuccessful();
        self::assertResponseNotHasHeader('X-Debug-Token');
        self::assertResponseNotHasHeader('X-Debug-Token-Link');
    }

    public function testAnAnonymousCallerIsNeverProfiled(): void
    {
        $this->get('/api/me?_profile=1');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseNotHasHeader('X-Debug-Token');
        self::assertResponseNotHasHeader('X-Debug-Token-Link');
    }

    public function testProfilingOneRequestDoesNotProfileTheNextOne(): void
    {
        $this->signInAs($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID));
        $this->get('/api/me?_profile=1');
        self::assertResponseHasHeader('X-Debug-Token');

        $this->get('/api/me');

        self::assertResponseNotHasHeader('X-Debug-Token');
    }

    public function testAProfiledRequestDeletesTheProfilesOlderThanADay(): void
    {
        $this->storeProfile(self::EXPIRED_TOKEN, time() - self::MORE_THAN_ONE_DAY);
        $this->storeProfile(self::RECENT_TOKEN, time() - self::ONE_HOUR);
        $this->signInAs($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID));

        $this->get('/api/me?_profile=1');

        self::assertNull($this->storage()->read(self::EXPIRED_TOKEN));
        self::assertInstanceOf(Profile::class, $this->storage()->read(self::RECENT_TOKEN));
    }

    public function testARequestThatIsNotProfiledDeletesNothing(): void
    {
        $this->storeProfile(self::EXPIRED_TOKEN, time() - self::MORE_THAN_ONE_DAY);
        $this->signInAs($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID));

        $this->get('/api/me');

        self::assertInstanceOf(Profile::class, $this->storage()->read(self::EXPIRED_TOKEN));
    }

    private function storage(): ExpiringProfilerStorage
    {
        return self::getContainer()->get(ExpiringProfilerStorage::class);
    }

    private function storeProfile(string $token, int $time): void
    {
        $profile = new Profile($token);
        $profile->setTime($time);
        $profile->setUrl('http://localhost/api/me');
        $profile->setMethod('GET');
        $profile->setStatusCode(200);
        $profile->setIp('127.0.0.1');

        $this->storage()->write($profile);
    }

    private function debugToken(): string
    {
        return (string) $this->client->getResponse()->headers->get('X-Debug-Token');
    }

    private function signInAs(User $user): void
    {
        $this->em->clear();
        $this->client->loginUser($this->em->find(User::class, $user->getId()), 'api');
    }

    private function get(string $uri): void
    {
        $this->client->request('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json']);
    }

    private function persistedUser(int $eveCharacterId): User
    {
        $user = new User();
        $character = (new Character())
            ->setEveCharacterId($eveCharacterId)
            ->setName('Pilot '.$eveCharacterId)
            ->setCorporationId(98_000_001)
            ->setCorporationName('Test Corp');
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($user);
        $this->em->persist($character);
        $this->em->flush();

        return $user;
    }
}
