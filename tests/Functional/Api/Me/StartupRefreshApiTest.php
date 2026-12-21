<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Me;

use App\Constant\EveConstants;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Enum\StartupRefreshPolicy;
use App\Message\SyncCharacterAssets;
use App\Message\SyncCharacterPlanetaryColonies;
use App\Message\SyncCharacterWalletTransactions;
use App\Message\SyncUserBlueprints;
use App\Message\SyncUserIndustryJobs;
use App\Message\SyncUserMiningData;
use App\Service\Sync\WalletReadingDueness;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

#[Group('issue-1496')]
final class StartupRefreshApiTest extends WebTestCase
{
    private const string ENDPOINT = '/api/me/startup-refresh';
    private const int ARIA_CORPORATION_ID = 98_496_201;
    private const int DORN_CORPORATION_ID = 98_496_202;
    private const string PERSONAL_JOBS_SCOPE = 'esi-industry.read_character_jobs.v1';
    private const string PLANETARY_SCOPE = 'esi-planets.manage_planets.v1';
    private const string MINING_SCOPE = 'esi-industry.read_character_mining.v1';
    private const string ARIA_ASSETS_LAST_SYNC_AT = '2026-12-20 09:30:00';

    private const array EVERY_SCOPE = [
        EveConstants::CHARACTER_ASSETS_SCOPE,
        self::PERSONAL_JOBS_SCOPE,
        EveConstants::CHARACTER_BLUEPRINTS_SCOPE,
        self::PLANETARY_SCOPE,
        WalletReadingDueness::WALLET_SCOPE,
        self::MINING_SCOPE,
    ];

    private const array EVERY_SYNC_TYPE = [
        'character-assets',
        'industry-jobs',
        'blueprints',
        'planetary',
        'corporation-assets',
        'wallet-transactions',
        'mining',
    ];

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private int $nextEveCharacterId = 2_114_962_001;
    private User $aria;
    private Character $ariaPilot;
    private User $dorn;
    private Character $dornPilot;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $this->aria = $this->persistUser('Aria Solberg', self::ARIA_CORPORATION_ID);
        $this->ariaPilot = $this->aria->getMainCharacter() ?? throw new \LogicException('Aria has no main character');
        $this->ariaPilot->setLastSyncAt(new \DateTimeImmutable(self::ARIA_ASSETS_LAST_SYNC_AT, new \DateTimeZone('UTC')));
        $this->dorn = $this->persistUser('Dorn Achar', self::DORN_CORPORATION_ID);
        $this->dornPilot = $this->dorn->getMainCharacter() ?? throw new \LogicException('Dorn has no main character');
        $this->em->flush();
    }

    public function testAnonymousCallIsRefusedWith401AndNothingIsDispatched(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->em->flush();

        $this->post();

        self::assertResponseStatusCodeSame(401);
        self::assertSame([], $this->dispatchedMessages());
    }

    public function testNeverPolicyAnswersThatItDoesNotApplyAndDispatchesNothing(): void
    {
        $this->client->loginUser($this->aria, 'api');

        $this->post();

        self::assertResponseStatusCodeSame(200);
        $response = $this->responseJson();
        self::assertArrayHasKey('applies', $response);
        self::assertFalse($response['applies']);
        self::assertSame([], $this->dispatchedMessages());
        $this->em->refresh($this->aria);
        self::assertNull($this->aria->getStartupRefreshLastRunAt());
    }

    public function testAlwaysPolicyAnswersOneEntryPerSyncLineWithItsStatusExpectedCountAndLastRead(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->em->flush();
        $this->client->loginUser($this->aria, 'api');

        $this->post();

        self::assertResponseStatusCodeSame(200);
        $response = $this->responseJson();
        self::assertArrayHasKey('applies', $response);
        self::assertTrue($response['applies']);
        self::assertArrayHasKey('syncs', $response);
        $syncs = [];
        foreach ($response['syncs'] as $sync) {
            self::assertArrayHasKey('syncType', $sync);
            self::assertArrayHasKey('status', $sync);
            self::assertArrayHasKey('expected', $sync);
            self::assertArrayHasKey('lastReadAt', $sync);
            $syncs[$sync['syncType']] = $sync;
        }
        self::assertEqualsCanonicalizing(self::EVERY_SYNC_TYPE, array_keys($syncs));
        self::assertCount(count(self::EVERY_SYNC_TYPE), $response['syncs']);
        self::assertSame(
            [
                'character-assets' => ['started', 1],
                'industry-jobs' => ['started', 1],
                'blueprints' => ['started', 1],
                'planetary' => ['started', 1],
                'corporation-assets' => ['unavailable', 0],
                'wallet-transactions' => ['started', 1],
                'mining' => ['started', 1],
            ],
            array_map(static fn (array $sync): array => [$sync['status'], $sync['expected']], $syncs),
        );
        self::assertIsString($syncs['character-assets']['lastReadAt']);
        self::assertSame(
            (new \DateTimeImmutable(self::ARIA_ASSETS_LAST_SYNC_AT, new \DateTimeZone('UTC')))->getTimestamp(),
            (new \DateTimeImmutable($syncs['character-assets']['lastReadAt']))->getTimestamp(),
        );
        foreach (['industry-jobs', 'blueprints', 'planetary', 'corporation-assets', 'wallet-transactions', 'mining'] as $syncTypeWithoutStoredData) {
            self::assertNull($syncs[$syncTypeWithoutStoredData]['lastReadAt'], $syncTypeWithoutStoredData);
        }
    }

    public function testApplyingThePolicyStoresTheMomentOfTheOpening(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->em->flush();
        $this->client->loginUser($this->aria, 'api');
        $beforeCall = time();

        $this->post();

        $afterCall = time();
        $this->em->refresh($this->aria);
        $lastRunAt = $this->aria->getStartupRefreshLastRunAt();
        self::assertNotNull($lastRunAt);
        self::assertGreaterThanOrEqual($beforeCall, $lastRunAt->getTimestamp());
        self::assertLessThanOrEqual($afterCall, $lastRunAt->getTimestamp());
    }

    public function testOnlyTheMessagesOfTheOpeningAreDispatchedForTheCharactersOfTheCallerAndNeverForAnotherUser(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->dorn->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->em->flush();
        $this->client->loginUser($this->aria, 'api');
        $ariaPilotId = (string) $this->ariaPilot->getId()?->toRfc4122();
        $ariaId = (string) $this->aria->getId()?->toRfc4122();

        $this->post();

        self::assertResponseStatusCodeSame(200);
        self::assertEqualsCanonicalizing(
            [
                'SyncCharacterAssets:' . $ariaPilotId,
                'SyncUserIndustryJobs:' . $ariaId,
                'SyncUserBlueprints:' . $ariaId,
                'SyncCharacterPlanetaryColonies:' . $ariaPilotId,
                'SyncCharacterWalletTransactions:' . $ariaPilotId,
                'SyncUserMiningData:' . $ariaId,
            ],
            array_map($this->describe(...), $this->dispatchedMessages()),
        );
    }

    private function post(): void
    {
        $this->client->request('POST', self::ENDPOINT, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json']);
    }

    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<object>
     */
    private function dispatchedMessages(): array
    {
        $messages = [];
        foreach (['messenger.transport.async', 'messenger.transport.on_demand'] as $transportId) {
            $transport = self::getContainer()->get($transportId);
            \assert($transport instanceof InMemoryTransport);
            foreach ($transport->getSent() as $envelope) {
                $messages[] = $envelope->getMessage();
            }
        }

        return $messages;
    }

    private function describe(object $message): string
    {
        return match (true) {
            $message instanceof SyncCharacterAssets => 'SyncCharacterAssets:' . $message->characterId,
            $message instanceof SyncCharacterPlanetaryColonies => 'SyncCharacterPlanetaryColonies:' . $message->characterId,
            $message instanceof SyncCharacterWalletTransactions => 'SyncCharacterWalletTransactions:' . $message->characterId,
            $message instanceof SyncUserIndustryJobs => 'SyncUserIndustryJobs:' . $message->userId,
            $message instanceof SyncUserBlueprints => 'SyncUserBlueprints:' . $message->userId,
            $message instanceof SyncUserMiningData => 'SyncUserMiningData:' . $message->userId,
            default => $message::class,
        };
    }

    private function persistUser(string $pilotName, int $corporationId): User
    {
        $character = (new Character())
            ->setEveCharacterId($this->nextEveCharacterId++)
            ->setName($pilotName)
            ->setCorporationId($corporationId)
            ->setCorporationName('Corporation ' . $corporationId);
        $token = (new EveToken())
            ->setAccessToken('access-' . $pilotName)
            ->setRefreshTokenEncrypted('refresh-' . $pilotName)
            ->setAccessTokenExpiresAt(new \DateTimeImmutable('+20 minutes'))
            ->setScopes(self::EVERY_SCOPE);
        $character->setEveToken($token);
        $user = new User();
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($user);
        $this->em->persist($character);
        $this->em->persist($token);
        $this->em->flush();

        return $user;
    }
}
