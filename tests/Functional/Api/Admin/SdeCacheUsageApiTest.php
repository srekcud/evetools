<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Admin;

use App\Entity\Character;
use App\Entity\User;
use App\Industry\Infrastructure\Sde\ApcuAccess;
use App\Industry\Infrastructure\Sde\SdeCacheUsage;
use App\Tests\Unit\Industry\Infrastructure\Sde\InMemoryApcuAccess;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[Group('issue-1867')]
final class SdeCacheUsageApiTest extends WebTestCase
{
    private const int ADMIN_EVE_CHARACTER_ID = 2_113_867_201;
    private const int OTHER_EVE_CHARACTER_ID = 2_113_867_202;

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

    public function testAdminReadsTheCountersAddedWhenTheRequestTerminates(): void
    {
        self::getContainer()->set(ApcuAccess::class, new InMemoryApcuAccess());
        $this->client->loginUser($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID), 'api');
        $usage = self::getContainer()->get(SdeCacheUsage::class);
        $usage->recordHit();
        $usage->recordHit();
        $usage->recordMiss();
        self::getContainer()->get('event_dispatcher')->dispatch(
            new TerminateEvent(self::$kernel, new Request(), new Response()),
            KernelEvents::TERMINATE,
        );

        $this->requestUsage();

        self::assertResponseStatusCodeSame(200);
        $payload = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($payload['apcuEnabled']);
        self::assertSame(InMemoryApcuAccess::USED_MEMORY_BYTES, $payload['usedMemoryBytes']);
        self::assertSame(InMemoryApcuAccess::TOTAL_MEMORY_BYTES, $payload['totalMemoryBytes']);
        self::assertSame(2, $payload['hits']);
        self::assertSame(1, $payload['misses']);
        self::assertSame('2027-01-15T08:00:00+00:00', $payload['since']);
    }

    public function testUnknownFiguresStayInThePayloadAsNullWhenApcuIsDisabled(): void
    {
        self::getContainer()->set(ApcuAccess::class, new InMemoryApcuAccess(enabled: false));
        $this->client->loginUser($this->persistedUser(self::ADMIN_EVE_CHARACTER_ID), 'api');

        $this->requestUsage();

        self::assertResponseStatusCodeSame(200);
        $payload = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertFalse($payload['apcuEnabled']);
        foreach (['usedMemoryBytes', 'totalMemoryBytes', 'hits', 'misses', 'since'] as $key) {
            self::assertArrayHasKey($key, $payload);
            self::assertNull($payload[$key], $key);
        }
    }

    public function testNonAdminIsForbidden(): void
    {
        $this->client->loginUser($this->persistedUser(self::OTHER_EVE_CHARACTER_ID), 'api');

        $this->requestUsage();

        self::assertResponseStatusCodeSame(403);
    }

    private function requestUsage(): void
    {
        $this->client->request('GET', '/api/admin/sde-cache', server: ['HTTP_ACCEPT' => 'application/json']);
    }

    private function persistedUser(int $eveCharacterId): User
    {
        $user = new User();
        $character = (new Character())
            ->setEveCharacterId($eveCharacterId)
            ->setName('Pilot ' . $eveCharacterId)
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
