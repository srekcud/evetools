<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Admin;

use App\Entity\Character;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1904')]
final class ServerTimingApiTest extends WebTestCase
{
    private const ADMIN_EVE_CHARACTER_ID = 2_113_904_001;
    private const OTHER_EVE_CHARACTER_ID = 2_113_904_002;
    private const UNKNOWN_USER_ID = '00000000-0000-0000-0000-000000000000';
    private const HEADER_SHAPE = '/^total;dur=\d+\.\d, sql;dur=\d+\.\d;desc="[1-9]\d* queries", esi;dur=\d+\.\d;desc="\d+ calls", esi-cache;desc="\d+ hits", other;dur=\d+\.\d$/';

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
        parent::tearDown();
    }

    public function testAnAdminReceivesTheServerTimingHeaderOnAnApiResponse(): void
    {
        $this->client->loginUser($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID), 'api');

        $this->get('/api/me');

        self::assertResponseIsSuccessful();
        self::assertMatchesRegularExpression(self::HEADER_SHAPE, $this->serverTiming());
    }

    public function testAnAdminReceivesTheServerTimingHeaderOnAnErrorResponse(): void
    {
        $this->client->loginUser($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID), 'api');

        $this->get('/api/admin/users/'.self::UNKNOWN_USER_ID);

        self::assertResponseStatusCodeSame(404);
        self::assertMatchesRegularExpression(self::HEADER_SHAPE, $this->serverTiming());
    }

    public function testAUserWhoIsNotAdminReceivesNoServerTimingHeader(): void
    {
        $this->client->loginUser($this->persistedUser(self::OTHER_EVE_CHARACTER_ID), 'api');

        $this->get('/api/me');

        self::assertResponseIsSuccessful();
        self::assertResponseNotHasHeader('Server-Timing');
    }

    public function testAnAnonymousCallerReceivesNoServerTimingHeader(): void
    {
        $this->get('/api/me');

        self::assertResponseStatusCodeSame(401);
        self::assertResponseNotHasHeader('Server-Timing');
    }

    public function testTheCountsOfARequestDoNotCarryOverToTheNextOne(): void
    {
        $this->client->loginUser($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID), 'api');
        $this->get('/api/me');

        $this->get('/api/me');
        $secondQueryCount = $this->queryCount();
        $this->get('/api/me');

        self::assertSame($secondQueryCount, $this->queryCount());
    }

    private function get(string $uri): void
    {
        $this->client->request('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json']);
    }

    private function serverTiming(): string
    {
        self::assertResponseHasHeader('Server-Timing');

        return (string) $this->client->getResponse()->headers->get('Server-Timing');
    }

    private function queryCount(): int
    {
        $header = $this->serverTiming();
        self::assertSame(1, preg_match('/desc="(\d+) queries"/', $header, $matches), $header);

        return (int) $matches[1];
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
