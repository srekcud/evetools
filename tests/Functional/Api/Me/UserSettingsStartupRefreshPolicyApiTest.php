<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Me;

use App\Entity\Character;
use App\Entity\User;
use App\Enum\StartupRefreshPolicy;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1496')]
final class UserSettingsStartupRefreshPolicyApiTest extends WebTestCase
{
    private const int CORPORATION_ID = 98_496_101;
    private const string LAST_RUN_AT = '2026-12-20 08:15:00';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private int $nextEveCharacterId = 2_114_961_001;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testSettingsExposeTheNeverPolicyAndNoLastRunByDefault(): void
    {
        $user = $this->persistUserWithCharacter();

        $settings = $this->getSettings($user);

        self::assertResponseStatusCodeSame(200);
        self::assertArrayHasKey('startupRefreshPolicy', $settings);
        self::assertSame('never', $settings['startupRefreshPolicy']);
        self::assertArrayHasKey('startupRefreshLastRunAt', $settings);
        self::assertNull($settings['startupRefreshLastRunAt']);
    }

    public function testSettingsExposeTheStoredPolicyAndTheMomentOfTheLastRun(): void
    {
        $user = $this->persistUserWithCharacter();
        $lastRunAt = new \DateTimeImmutable(self::LAST_RUN_AT, new \DateTimeZone('UTC'));
        $user->setStartupRefreshPolicy(StartupRefreshPolicy::Daily)->setStartupRefreshLastRunAt($lastRunAt);
        $this->em->flush();

        $settings = $this->getSettings($user);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('daily', $settings['startupRefreshPolicy']);
        self::assertIsString($settings['startupRefreshLastRunAt']);
        self::assertSame($lastRunAt->getTimestamp(), (new \DateTimeImmutable($settings['startupRefreshLastRunAt']))->getTimestamp());
    }

    public function testPatchStoresTheChosenPolicyAndAnswersWithIt(): void
    {
        $user = $this->persistUserWithCharacter();

        $this->patch($user, ['startupRefreshPolicy' => 'always']);

        self::assertResponseStatusCodeSame(200);
        $response = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('startupRefreshPolicy', $response);
        self::assertSame('always', $response['startupRefreshPolicy']);
        $this->em->refresh($user);
        self::assertSame(StartupRefreshPolicy::Always, $user->getStartupRefreshPolicy());
    }

    public function testPatchWithAValueOutsideTheEnumIsRefusedWith422AndTheStoredPolicyIsKept(): void
    {
        $user = $this->persistUserWithCharacter();
        $user->setStartupRefreshPolicy(StartupRefreshPolicy::Daily);
        $this->em->flush();

        $this->patch($user, ['startupRefreshPolicy' => 'hourly']);

        self::assertResponseStatusCodeSame(422);
        $this->em->refresh($user);
        self::assertSame(StartupRefreshPolicy::Daily, $user->getStartupRefreshPolicy());
    }

    public function testPatchWithoutThePolicyLeavesItUnchanged(): void
    {
        $user = $this->persistUserWithCharacter();
        $user->setStartupRefreshPolicy(StartupRefreshPolicy::Daily);
        $this->em->flush();

        $this->patch($user, ['preferredMarketStructureId' => null, 'preferredMarketStructureName' => null]);

        self::assertResponseStatusCodeSame(200);
        $this->em->refresh($user);
        self::assertSame(StartupRefreshPolicy::Daily, $user->getStartupRefreshPolicy());
    }

    public function testPatchDoesNotLetTheClientWriteTheMomentOfTheLastRun(): void
    {
        $user = $this->persistUserWithCharacter();

        $this->patch($user, ['startupRefreshPolicy' => 'daily', 'startupRefreshLastRunAt' => '2026-12-21T12:00:00+00:00']);

        $this->em->refresh($user);
        self::assertSame(StartupRefreshPolicy::Daily, $user->getStartupRefreshPolicy());
        self::assertNull($user->getStartupRefreshLastRunAt());
    }

    private function getSettings(User $user): array
    {
        $this->client->loginUser($user, 'api');
        $this->client->request('GET', '/api/me/settings', server: ['HTTP_ACCEPT' => 'application/json']);

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function patch(User $user, array $payload): void
    {
        $this->client->loginUser($user, 'api');
        $this->client->request(
            'PATCH',
            '/api/me/settings',
            server: ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    private function persistUserWithCharacter(): User
    {
        $character = (new Character())
            ->setEveCharacterId($this->nextEveCharacterId++)
            ->setName('Pilot ' . $this->nextEveCharacterId)
            ->setCorporationId(self::CORPORATION_ID)
            ->setCorporationName('Startup Refresh Settings Corp');
        $user = new User();
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($user);
        $this->em->persist($character);
        $this->em->flush();

        return $user;
    }
}
