<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Planetary;

use App\Entity\Character;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1875')]
final class PlanetarySupplyRefillSettingsApiTest extends WebTestCase
{
    private const string SETTINGS_URI = '/api/planetary/settings';
    private const int ALICE_EVE_ID = 2_118_750_001;
    private const int BOB_EVE_ID = 2_118_750_002;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $alice;
    private User $bob;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $this->alice = $this->persistPilot('Alice Tarn', self::ALICE_EVE_ID);
        $this->bob = $this->persistPilot('Bob Kess', self::BOB_EVE_ID);
    }

    public function testANewUserReadsFourDaysNoRoundingAndOptimizeOff(): void
    {
        $body = $this->read($this->alice);

        self::assertSame(4.0, $body['supplyDays']);
        self::assertSame(0, $body['supplyRoundingStep']);
        self::assertFalse($body['supplyOptimized']);
    }

    public function testTheRefillSettingsAreStoredForTheUserAloneAndReadBack(): void
    {
        $this->alice->setPlanetaryCoverageWeeks(9);
        $this->em->flush();

        $patched = $this->patch($this->alice, ['supplyDays' => 6.5, 'supplyRoundingStep' => 1000, 'supplyOptimized' => true]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(6.5, $patched['supplyDays']);
        self::assertSame(9, $patched['coverageWeeks']);
        $reread = $this->read($this->alice);
        self::assertSame(6.5, $reread['supplyDays']);
        self::assertSame(1000, $reread['supplyRoundingStep']);
        self::assertTrue($reread['supplyOptimized']);
        $other = $this->read($this->bob);
        self::assertSame(4.0, $other['supplyDays']);
        self::assertSame(0, $other['supplyRoundingStep']);
        self::assertFalse($other['supplyOptimized']);
    }

    public function testAWholeNumberOfDaysIsAcceptedUpToNinetyDays(): void
    {
        $this->patch($this->alice, ['supplyDays' => 90]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(90.0, $this->read($this->alice)['supplyDays']);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function refusedRefillSettings(): iterable
    {
        yield 'zero days' => [['supplyDays' => 0], 'supplyDays'];
        yield 'negative days' => [['supplyDays' => -1], 'supplyDays'];
        yield 'above ninety days' => [['supplyDays' => 90.5], 'supplyDays'];
        yield 'a rounding step outside the choices' => [['supplyRoundingStep' => 10], 'supplyRoundingStep'];
        yield 'a negative rounding step' => [['supplyRoundingStep' => -100], 'supplyRoundingStep'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('refusedRefillSettings')]
    public function testAnInvalidRefillSettingIsRefusedOnItsFieldAndNothingIsWritten(array $payload, string $field): void
    {
        $body = $this->patch($this->alice, $payload + ['supplyOptimized' => true]);

        self::assertResponseStatusCodeSame(422);
        self::assertContains($field, array_column($body['violations'], 'propertyPath'));
        $reread = $this->read($this->alice);
        self::assertSame(4.0, $reread['supplyDays']);
        self::assertSame(0, $reread['supplyRoundingStep']);
        self::assertFalse($reread['supplyOptimized']);
    }

    /**
     * @return array<string, mixed>
     */
    private function read(User $user): array
    {
        $this->actAs($user);
        $this->client->request('GET', self::SETTINGS_URI, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(200);

        return $this->responseJson();
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function patch(User $user, array $payload): array
    {
        $this->actAs($user);
        $this->client->request(
            'PATCH',
            self::SETTINGS_URI,
            server: ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode($payload, JSON_THROW_ON_ERROR),
        );

        return $this->responseJson();
    }

    private function actAs(User $user): void
    {
        $this->client->getKernel()->boot();
        $this->client->loginUser($this->em->find(User::class, $user->getId()), 'api');
    }

    /**
     * @return array<string, mixed>
     */
    private function responseJson(): array
    {
        $content = (string) $this->client->getResponse()->getContent();

        return $content === '' ? [] : json_decode($content, true, flags: JSON_THROW_ON_ERROR);
    }

    private function persistPilot(string $name, int $eveCharacterId): User
    {
        $user = new User();
        $this->em->persist($user);
        $character = (new Character())
            ->setEveCharacterId($eveCharacterId)
            ->setName($name)
            ->setCorporationId(98_539_001)
            ->setCorporationName('Verhoeven Deep Core');
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($character);
        $this->em->flush();

        return $user;
    }
}
