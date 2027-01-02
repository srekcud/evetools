<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Service\ESI\EsiClient;
use App\Tests\Functional\Api\MiningOperation\SeedsBoostShipSde;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2219')]
final class CharacterFittingsApiTest extends WebTestCase
{
    use SeedsBoostShipSde;

    private const string FITTINGS_URI = '/api/industry/character-fittings';
    private const string DOCTRINES_URI = '/api/industry/doctrines';
    private const string FITTINGS_SCOPE = 'esi-fittings.read_fittings.v1';

    private const int RIFTER = 587;
    private const int AUTOCANNON = 484;
    private const int EMP_S = 185;
    private const int DAMAGE_CONTROL = 2048;
    private const int WARRIOR_I = 2486;
    private const int NANITE_REPAIR_PASTE = 28668;
    private const int TYPE_ABSENT_FROM_SDE = 999_999;

    private const int ARIA_EVE_ID = 2_219_000_041;
    private const int BRANN_EVE_ID = 2_219_000_042;
    private const int CLEO_EVE_ID = 2_219_000_043;
    private const int BOB_EVE_ID = 2_219_000_051;

    private const string RIFTER_BRAWL_EFT = "[Rifter, Rifter brawl]\nDamage Control II\n\n200mm AutoCannon I, EMP S\n\nWarrior I x5\n\nNanite Repair Paste x100";

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $alice;
    private User $bob;
    private User $carol;
    private ?User $actingUser = null;

    /** @var list<string> */
    private array $requestedEndpoints = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $this->seedFittingsSde();
        $this->alice = $this->persistUser([
            ['Brann Holt', self::BRANN_EVE_ID, ['esi-skills.read_skills.v1']],
            ['Aria Solberg', self::ARIA_EVE_ID, [self::FITTINGS_SCOPE]],
        ]);
        $this->bob = $this->persistUser([['Bob Lenoir', self::BOB_EVE_ID, [self::FITTINGS_SCOPE]]]);
        $this->carol = $this->persistUser([['Cleo Vance', self::CLEO_EVE_ID, ['esi-skills.read_skills.v1']]]);
        $this->em->flush();

        $this->stubEsi();
    }

    public function testEachCharacterOfTheUserIsReadWithItsFittingsSortedByNameAndACharacterWithoutTheScopeHasNoFittings(): void
    {
        $this->actAs($this->alice);

        $this->request('GET', self::FITTINGS_URI);

        self::assertResponseIsSuccessful();
        $json = $this->responseJson();
        self::assertArrayHasKey('id', $json);
        self::assertSame('me', $json['id']);
        self::assertArrayHasKey('characters', $json);
        self::assertSame(
            [
                [
                    'characterId' => self::ARIA_EVE_ID,
                    'characterName' => 'Aria Solberg',
                    'status' => 'read',
                    'fittings' => [
                        [
                            'fittingId' => 7_219_602,
                            'name' => 'Alpha scout',
                            'hullTypeId' => self::RIFTER,
                            'hullName' => 'Rifter',
                            'itemCount' => 1,
                            'eft' => "[Rifter, Alpha scout]\nType #999999",
                        ],
                        [
                            'fittingId' => 7_219_601,
                            'name' => 'Rifter brawl',
                            'hullTypeId' => self::RIFTER,
                            'hullName' => 'Rifter',
                            'itemCount' => 5,
                            'eft' => self::RIFTER_BRAWL_EFT,
                        ],
                    ],
                ],
                [
                    'characterId' => self::BRANN_EVE_ID,
                    'characterName' => 'Brann Holt',
                    'status' => 'missing_scope',
                    'fittings' => [],
                ],
            ],
            $json['characters'],
        );
        self::assertSame(['/characters/'.self::ARIA_EVE_ID.'/fittings/'], array_values(array_unique($this->requestedEndpoints)));
    }

    public function testTokenWithoutTheFittingsScopeIsReportedMissingScopeWithAnEmptyListAndNoEsiCall(): void
    {
        $this->actAs($this->carol);

        $this->request('GET', self::FITTINGS_URI);

        self::assertResponseIsSuccessful();
        $characters = $this->responseJson()['characters'];
        self::assertCount(1, $characters);
        self::assertArrayHasKey('status', $characters[0]);
        self::assertSame('missing_scope', $characters[0]['status']);
        self::assertArrayHasKey('fittings', $characters[0]);
        self::assertSame([], $characters[0]['fittings']);
        self::assertSame([], $this->requestedEndpoints);
    }

    public function testAnonymousVisitorsAreRefused(): void
    {
        $this->request('GET', self::FITTINGS_URI);

        self::assertResponseStatusCodeSame(401);
    }

    public function testTheEftOfAReadFittingPastedIntoADoctrineCreatesAFitWithTheSameHullAndTheSameEntries(): void
    {
        $this->actAs($this->alice);
        $this->request('GET', self::FITTINGS_URI);
        $eft = $this->responseJson()['characters'][0]['fittings'][1]['eft'];

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Rifter wing', 'eft' => $eft]);

        self::assertResponseStatusCodeSame(201);
        $fits = $this->responseJson()['fits'];
        self::assertCount(1, $fits);
        self::assertSame(['Rifter brawl', self::RIFTER, 'Rifter', []], [$fits[0]['name'], $fits[0]['hullTypeId'], $fits[0]['hullName'], $fits[0]['unresolvedNames']]);
        self::assertSame(
            [
                [self::DAMAGE_CONTROL, 'Damage Control II', 'module'],
                [self::AUTOCANNON, '200mm AutoCannon I', 'module'],
                [self::EMP_S, 'EMP S', 'charge'],
                [self::WARRIOR_I, 'Warrior I', 'drone'],
            ],
            array_map(static fn (array $entry): array => [$entry['typeId'], $entry['typeName'], $entry['kind']], $fits[0]['entries']),
        );
    }

    public function testFittingWithATypeAbsentFromTheSdeIsPastedWithItsPlaceholderNameAsAnUnresolvedName(): void
    {
        $this->actAs($this->alice);
        $this->request('GET', self::FITTINGS_URI);
        $eft = $this->responseJson()['characters'][0]['fittings'][0]['eft'];

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Scouts', 'eft' => $eft]);

        self::assertResponseStatusCodeSame(201);
        $fits = $this->responseJson()['fits'];
        self::assertSame(['Type #'.self::TYPE_ABSENT_FROM_SDE], $fits[0]['unresolvedNames']);
        self::assertSame([], $fits[0]['entries']);
    }

    private function stubEsi(): void
    {
        $answer = function (string $endpoint): array {
            $this->requestedEndpoints[] = $endpoint;

            return match ($endpoint) {
                '/characters/'.self::ARIA_EVE_ID.'/fittings/' => [
                    [
                        'fitting_id' => 7_219_601,
                        'name' => 'Rifter brawl',
                        'description' => 'Close range',
                        'ship_type_id' => self::RIFTER,
                        'items' => [
                            ['type_id' => self::NANITE_REPAIR_PASTE, 'flag' => 'Cargo', 'quantity' => 100],
                            ['type_id' => self::EMP_S, 'flag' => 'HiSlot0', 'quantity' => 1],
                            ['type_id' => self::WARRIOR_I, 'flag' => 'DroneBay', 'quantity' => 5],
                            ['type_id' => self::AUTOCANNON, 'flag' => 'HiSlot0', 'quantity' => 1],
                            ['type_id' => self::DAMAGE_CONTROL, 'flag' => 'LoSlot0', 'quantity' => 1],
                        ],
                    ],
                    [
                        'fitting_id' => 7_219_602,
                        'name' => 'Alpha scout',
                        'description' => '',
                        'ship_type_id' => self::RIFTER,
                        'items' => [['type_id' => self::TYPE_ABSENT_FROM_SDE, 'flag' => 'MedSlot0', 'quantity' => 1]],
                    ],
                ],
                '/characters/'.self::BOB_EVE_ID.'/fittings/' => [
                    ['fitting_id' => 7_219_699, 'name' => 'Bob private fit', 'description' => '', 'ship_type_id' => self::RIFTER, 'items' => []],
                ],
                default => self::fail('Unexpected ESI call '.$endpoint),
            };
        };
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturnCallback($answer);
        $esiClient->method('getWithCache')->willReturnCallback($answer);
        self::getContainer()->set(EsiClient::class, $esiClient);
    }

    private function seedFittingsSde(): void
    {
        $ships = $this->sdeCategory($this->em, 6, 'Ship');
        $modules = $this->sdeCategory($this->em, 7, 'Module');
        $charges = $this->sdeCategory($this->em, 8, 'Charge');
        $drones = $this->sdeCategory($this->em, 18, 'Drone');
        $frigates = $this->sdeGroup($this->em, 25, 'Frigate', $ships);
        $projectileWeapons = $this->sdeGroup($this->em, 55, 'Projectile Weapon', $modules);
        $damageControls = $this->sdeGroup($this->em, 60, 'Damage Control', $modules);
        $projectileAmmo = $this->sdeGroup($this->em, 83, 'Projectile Ammo', $charges);
        $repairPaste = $this->sdeGroup($this->em, 1010, 'Repair Paste', $charges);
        $combatDrones = $this->sdeGroup($this->em, 100, 'Combat Drone', $drones);

        $this->sdeType($this->em, self::RIFTER, 'Rifter', $frigates);
        $this->sdeType($this->em, self::AUTOCANNON, '200mm AutoCannon I', $projectileWeapons);
        $this->sdeType($this->em, self::DAMAGE_CONTROL, 'Damage Control II', $damageControls);
        $this->sdeType($this->em, self::EMP_S, 'EMP S', $projectileAmmo);
        $this->sdeType($this->em, self::NANITE_REPAIR_PASTE, 'Nanite Repair Paste', $repairPaste);
        $this->sdeType($this->em, self::WARRIOR_I, 'Warrior I', $combatDrones);
    }

    /**
     * @param list<array{string, int, list<string>}> $characters
     */
    private function persistUser(array $characters): User
    {
        $user = new User();
        foreach ($characters as [$name, $eveCharacterId, $scopes]) {
            $character = (new Character())
                ->setEveCharacterId($eveCharacterId)
                ->setName($name)
                ->setCorporationId(98_219_002)
                ->setCorporationName('Corporation 98219002');
            $token = (new EveToken())
                ->setAccessToken('access-'.$name)
                ->setRefreshTokenEncrypted('refresh-'.$name)
                ->setAccessTokenExpiresAt(new \DateTimeImmutable('+20 minutes'))
                ->setScopes($scopes);
            $character->setEveToken($token);
            $user->addCharacter($character);
            $this->em->persist($character);
            $this->em->persist($token);
        }
        $user->setMainCharacter($user->getCharacters()->first());
        $this->em->persist($user);

        return $user;
    }

    private function actAs(User $user): void
    {
        $this->actingUser = $user;
        $this->client->getKernel()->boot();
        $this->client->loginUser($this->em->find(User::class, $user->getId()), 'api');
    }

    private function request(string $method, string $uri, array|object|null $body = null): void
    {
        if (null !== $this->actingUser) {
            $this->client->getKernel()->boot();
            $this->client->loginUser($this->em->find(User::class, $this->actingUser->getId()), 'api');
        }
        $this->client->request(
            $method,
            $uri,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR),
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
