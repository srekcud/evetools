<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Admin;

use App\Entity\Character;
use App\Entity\User;
use App\Service\Timing\RequestTiming;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1904')]
#[Group('issue-2077')]
final class ServerTimingApiTest extends WebTestCase
{
    private const ADMIN_EVE_CHARACTER_ID = 2_113_904_001;
    private const OTHER_EVE_CHARACTER_ID = 2_113_904_002;
    private const LEFTOVER_QUERIES = 500;
    private const CYCLES_TO_COLLECT = 20_000;
    private const UNKNOWN_USER_ID = '00000000-0000-0000-0000-000000000000';
    private const HEADER_SHAPE = '/^total;dur=\d+\.\d, sql;dur=\d+\.\d;desc="[1-9]\d* queries", esi;dur=\d+\.\d;desc="\d+ calls", esi-cache;desc="\d+ hits", cache;dur=\d+\.\d;desc="\d+ reads, \d+ misses", hydrate;dur=\d+\.\d, gc;dur=\d+\.\d;desc="\d+ runs", peak-memory;desc="[1-9]\d*\.\d MiB", other;dur=\d+\.\d$/';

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
        $this->signInAs($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID));

        $this->get('/api/me');

        self::assertResponseIsSuccessful();
        self::assertMatchesRegularExpression(self::HEADER_SHAPE, $this->serverTiming());
    }

    public function testAnAdminReceivesTheServerTimingHeaderOnAnErrorResponse(): void
    {
        $this->signInAs($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID));

        $this->get('/api/admin/users/'.self::UNKNOWN_USER_ID);

        self::assertResponseStatusCodeSame(404);
        self::assertMatchesRegularExpression(self::HEADER_SHAPE, $this->serverTiming());
    }

    public function testAUserWhoIsNotAdminReceivesNoServerTimingHeader(): void
    {
        $this->signInAs($this->persistedUser(self::OTHER_EVE_CHARACTER_ID));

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

    public function testCountsRecordedBeforeARequestAreNotPartOfIt(): void
    {
        $this->signInAs($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID));
        $timing = self::getContainer()->get(RequestTiming::class);
        for ($statement = 0; $statement < self::LEFTOVER_QUERIES; ++$statement) {
            $timing->recordSql(1.0);
        }

        $this->get('/api/me');

        self::assertLessThan(self::LEFTOVER_QUERIES, $this->queryCount());
    }

    public function testGarbageCollectionRunBeforeTheRequestIsNotPartOfIt(): void
    {
        $this->signInAs($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID));
        $this->collectGarbageOfManyCycles();
        $runsBefore = gc_status()['runs'];

        $this->get('/api/me');

        self::assertLessThanOrEqual(gc_status()['runs'] - $runsBefore, $this->garbageCollectionRuns());
    }

    private function collectGarbageOfManyCycles(): void
    {
        for ($cycle = 0; $cycle < self::CYCLES_TO_COLLECT; ++$cycle) {
            $first = new \stdClass();
            $second = new \stdClass();
            $first->other = $second;
            $second->other = $first;
        }
        gc_collect_cycles();
    }

    private function garbageCollectionRuns(): int
    {
        $header = $this->serverTiming();
        self::assertSame(1, preg_match('/gc;dur=\d+\.\d;desc="(\d+) runs"/', $header, $matches), $header);

        return (int) $matches[1];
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
