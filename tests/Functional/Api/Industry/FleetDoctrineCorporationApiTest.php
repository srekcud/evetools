<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\CachedCharacterSkill;
use App\Entity\Character;
use App\Entity\FleetDoctrine;
use App\Entity\FleetDoctrineFit;
use App\Entity\Sde\DgmTypeAttribute;
use App\Entity\User;
use App\Tests\Functional\Api\MiningOperation\SeedsBoostShipSde;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2249')]
final class FleetDoctrineCorporationApiTest extends WebTestCase
{
    use SeedsBoostShipSde;

    private const int RIFTER = 587;
    private const int AUTOCANNON = 484;
    private const int MINMATAR_FRIGATE = 3330;
    private const int GUNNERY = 3300;

    private const int CORPORATION = 98_249_001;
    private const int OTHER_CORPORATION = 98_249_002;
    private const int NPC_CORPORATION = 1_000_002;

    private static int $nextEveCharacterId = 2_249_000_001;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $owner;
    private FleetDoctrine $doctrine;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $this->seedSde();
        $this->owner = $this->persistUser(self::CORPORATION, [['Olga Owner', [self::MINMATAR_FRIGATE => 5, self::GUNNERY => 5]]], false);
        $this->doctrine = $this->persistDoctrine($this->owner);
        $this->em->flush();
    }

    public function testMemberWhoDidNotOptInNeverAppearsOnTheCorporationBoard(): void
    {
        $this->persistUser(self::CORPORATION, [['Quiet Member', [self::MINMATAR_FRIGATE => 5, self::GUNNERY => 5]]], false);
        $this->em->flush();

        $board = $this->boardFor($this->owner);

        self::assertSame([], $this->pilotNamesOf($board, self::CORPORATION));
    }

    public function testViewerWhoDidNotOptInDoesNotSeeTheirOwnCharactersOnTheBoardEither(): void
    {
        $board = $this->boardFor($this->owner);

        self::assertFalse($board['sharingEnabled']);
        self::assertSame([], $this->pilotNamesOf($board, self::CORPORATION));
    }

    public function testMemberWhoOptedInAppearsWithTheirVerdictAndOnlyTheSkillsTheyLack(): void
    {
        $this->persistUser(self::CORPORATION, [['Able Pilot', [self::MINMATAR_FRIGATE => 3, self::GUNNERY => 5]]], true);
        $this->persistUser(self::CORPORATION, [['Green Pilot', [self::MINMATAR_FRIGATE => 3, self::GUNNERY => 2]]], true);
        $this->em->flush();

        $board = $this->boardFor($this->owner);

        $pilots = $board['corporations'][0]['fits'][0]['pilots'];
        self::assertSame(
            [['Able Pilot', 'can_fly', []], ['Green Pilot', 'cannot_fly', [[self::GUNNERY, 'Gunnery', 3]]]],
            array_map(
                fn (array $pilot): array => [$pilot['characterName'], $pilot['verdict'], array_map(fn (array $skill): array => [$skill['skillId'], $skill['skillName'], $skill['requiredLevel']], $pilot['missingSkills'])],
                $pilots,
            ),
        );
        self::assertSame(['can_fly' => 1, 'unknown' => 0, 'cannot_fly' => 1], $board['corporations'][0]['fits'][0]['countByVerdict']);
    }

    public function testTheBoardNeverGivesTheHeldLevelsNorAnythingBeyondTheVerdictAndTheMissingSkills(): void
    {
        $this->persistUser(self::CORPORATION, [['Green Pilot', [self::MINMATAR_FRIGATE => 3, self::GUNNERY => 2]]], true);
        $this->em->flush();

        $board = $this->boardFor($this->owner);

        $pilot = $board['corporations'][0]['fits'][0]['pilots'][0];
        self::assertSame(['characterId', 'characterName', 'missingSkills', 'verdict'], $this->sortedKeys($pilot));
        self::assertSame(['requiredLevel', 'skillId', 'skillName'], $this->sortedKeys($pilot['missingSkills'][0]));
        self::assertStringNotContainsString('heldLevel', (string) $this->client->getResponse()->getContent());
    }

    public function testCharacterWhoseSkillsWereNeverSynchronisedIsUnknownNeverCannotFly(): void
    {
        $this->persistUser(self::CORPORATION, [['Fresh Pilot', null]], true);
        $this->em->flush();

        $board = $this->boardFor($this->owner);

        $pilot = $board['corporations'][0]['fits'][0]['pilots'][0];
        self::assertSame(['Fresh Pilot', 'unknown', []], [$pilot['characterName'], $pilot['verdict'], $pilot['missingSkills']]);
    }

    public function testMemberOfAnotherCorporationNeverAppearsEvenWhenOptedIn(): void
    {
        $this->persistUser(self::OTHER_CORPORATION, [['Stranger', [self::MINMATAR_FRIGATE => 5, self::GUNNERY => 5]]], true);
        $this->em->flush();

        $board = $this->boardFor($this->owner);

        self::assertSame([self::CORPORATION], array_column($board['corporations'], 'corporationId'));
        self::assertSame([], $this->pilotNamesOf($board, self::CORPORATION));
    }

    public function testOnlyTheCharacterThatIsInTheCorporationAppearsForAUserWithAnAltElsewhere(): void
    {
        $member = $this->persistUser(self::CORPORATION, [['Home Main', [self::MINMATAR_FRIGATE => 5, self::GUNNERY => 5]]], true);
        $this->persistCharacter($member, self::OTHER_CORPORATION, 'Far Alt', [self::MINMATAR_FRIGATE => 5, self::GUNNERY => 5]);
        $this->em->flush();

        $board = $this->boardFor($this->owner);

        self::assertSame(['Home Main'], $this->pilotNamesOf($board, self::CORPORATION));
    }

    public function testCharacterWhoseTokenIsInvalidNeverAppearsBecauseItsCorporationMayBeStale(): void
    {
        $member = $this->persistUser(self::CORPORATION, [['Revoked Pilot', [self::MINMATAR_FRIGATE => 5, self::GUNNERY => 5]]], true);
        $this->persistCharacter($member, self::CORPORATION, 'Valid Alt', [self::MINMATAR_FRIGATE => 5, self::GUNNERY => 5]);
        $member->getCharacters()->first()->markAuthInvalid();
        $this->em->flush();

        $board = $this->boardFor($this->owner);

        self::assertSame(['Valid Alt'], $this->pilotNamesOf($board, self::CORPORATION));
    }

    public function testViewerWhoseOnlyCharacterInACorporationHasAnInvalidTokenGetsNoBoardForIt(): void
    {
        $this->owner->getCharacters()->first()->markAuthInvalid();
        $this->persistUser(self::CORPORATION, [['Able Pilot', [self::MINMATAR_FRIGATE => 5, self::GUNNERY => 5]]], true);
        $this->em->flush();

        $board = $this->boardFor($this->owner);

        self::assertSame([], $board['corporations']);
    }

    public function testViewerWithAnAltInAnotherCorporationGetsOneBoardPerCorporation(): void
    {
        $this->persistCharacter($this->owner, self::OTHER_CORPORATION, 'Olga Alt', [self::MINMATAR_FRIGATE => 5]);
        $this->persistUser(self::OTHER_CORPORATION, [['Neighbour', [self::MINMATAR_FRIGATE => 1, self::GUNNERY => 3]]], true);
        $this->em->flush();

        $board = $this->boardFor($this->owner);

        self::assertSame([self::CORPORATION, self::OTHER_CORPORATION], array_column($board['corporations'], 'corporationId'));
        self::assertSame([], $this->pilotNamesOf($board, self::CORPORATION));
        self::assertSame(['Neighbour'], $this->pilotNamesOf($board, self::OTHER_CORPORATION));
    }

    public function testViewerWhoOptedInIsListedOnTheirOwnBoardAndSeesTheSharingFlag(): void
    {
        $this->owner->setShareSkillsWithCorporation(true);
        $this->em->flush();

        $board = $this->boardFor($this->owner);

        self::assertTrue($board['sharingEnabled']);
        self::assertSame(['Olga Owner'], $this->pilotNamesOf($board, self::CORPORATION));
    }

    public function testViewerInAnNpcCorporationOnlyGetsNoBoard(): void
    {
        $loner = $this->persistUser(self::NPC_CORPORATION, [['Lone Wolf', [self::MINMATAR_FRIGATE => 5]]], true);
        $this->persistUser(self::NPC_CORPORATION, [['Other Wolf', [self::MINMATAR_FRIGATE => 5]]], true);
        $lonerDoctrine = $this->persistDoctrine($loner);
        $this->em->flush();

        $this->request($loner, '/api/industry/doctrines/'.$lonerDoctrine->getId().'/corporation');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->responseJson()['corporations']);
    }

    public function testDoctrineOfAnotherUserIsNotFoundAndLeaksNothing(): void
    {
        $member = $this->persistUser(self::CORPORATION, [['Able Pilot', [self::MINMATAR_FRIGATE => 5, self::GUNNERY => 5]]], true);
        $this->em->flush();

        $this->request($member, '/api/industry/doctrines/'.$this->doctrine->getId().'/corporation');

        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('Rifter', (string) $this->client->getResponse()->getContent());
    }

    public function testUnknownOrMalformedDoctrineIdIsNotFound(): void
    {
        $this->request($this->owner, '/api/industry/doctrines/018f0000-0000-7000-8000-000000002249/corporation');
        self::assertResponseStatusCodeSame(404);

        $this->request($this->owner, '/api/industry/doctrines/not-a-uuid/corporation');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnauthenticatedRequestIsRefused(): void
    {
        $this->client->request('GET', '/api/industry/doctrines/'.$this->doctrine->getId().'/corporation', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    private function boardFor(User $viewer): array
    {
        $this->request($viewer, '/api/industry/doctrines/'.$this->doctrine->getId().'/corporation');
        self::assertResponseStatusCodeSame(200);

        return $this->responseJson();
    }

    private function pilotNamesOf(array $board, int $corporationId): array
    {
        foreach ($board['corporations'] as $corporation) {
            if ($corporation['corporationId'] === $corporationId) {
                return array_column($corporation['fits'][0]['pilots'], 'characterName');
            }
        }
        self::fail("No board for the corporation {$corporationId}");
    }

    private function sortedKeys(array $row): array
    {
        $keys = array_keys($row);
        sort($keys);

        return $keys;
    }

    private function seedSde(): void
    {
        $ships = $this->sdeCategory($this->em, 6, 'Ship');
        $modules = $this->sdeCategory($this->em, 7, 'Module');
        $skills = $this->sdeCategory($this->em, 16, 'Skill');
        $frigates = $this->sdeGroup($this->em, 25, 'Frigate', $ships);
        $projectileWeapons = $this->sdeGroup($this->em, 55, 'Projectile Weapon', $modules);
        $skillGroup = $this->sdeGroup($this->em, 255, 'Gunnery', $skills);
        $this->sdeType($this->em, self::RIFTER, 'Rifter', $frigates);
        $this->sdeType($this->em, self::AUTOCANNON, '200mm AutoCannon I', $projectileWeapons);
        $this->sdeType($this->em, self::MINMATAR_FRIGATE, 'Minmatar Frigate', $skillGroup);
        $this->sdeType($this->em, self::GUNNERY, 'Gunnery', $skillGroup);
        $this->requireSkill(self::RIFTER, 182, 277, self::MINMATAR_FRIGATE, 1);
        $this->requireSkill(self::AUTOCANNON, 182, 277, self::GUNNERY, 3);
    }

    private function requireSkill(int $typeId, int $skillAttribute, int $levelAttribute, int $skillId, int $level): void
    {
        $this->em->persist((new DgmTypeAttribute())->setTypeId($typeId)->setAttributeId($skillAttribute)->setValueInt($skillId));
        $this->em->persist((new DgmTypeAttribute())->setTypeId($typeId)->setAttributeId($levelAttribute)->setValueInt($level));
    }

    private function persistUser(int $corporationId, array $characters, bool $sharesSkills): User
    {
        $user = new User();
        $user->setShareSkillsWithCorporation($sharesSkills);
        foreach ($characters as [$name, $levelsBySkillId]) {
            $this->persistCharacter($user, $corporationId, $name, $levelsBySkillId);
        }
        $user->setMainCharacter($user->getCharacters()->first());
        $this->em->persist($user);

        return $user;
    }

    private function persistCharacter(User $user, int $corporationId, string $name, ?array $levelsBySkillId): void
    {
        $character = (new Character())
            ->setEveCharacterId(self::$nextEveCharacterId++)
            ->setName($name)
            ->setCorporationId($corporationId)
            ->setCorporationName("Corporation {$corporationId}");
        if (null !== $levelsBySkillId) {
            $character->setAllSkillsSyncedAt(new \DateTimeImmutable('2027-01-01T08:00:00+00:00'));
        }
        $user->addCharacter($character);
        $this->em->persist($character);
        foreach ($levelsBySkillId ?? [] as $skillId => $level) {
            $this->em->persist((new CachedCharacterSkill())->setCharacter($character)->setSkillId($skillId)->setLevel($level)->setCachedAt(new \DateTimeImmutable('2027-01-01T08:00:00+00:00')));
        }
    }

    private function persistDoctrine(User $owner): FleetDoctrine
    {
        $doctrine = (new FleetDoctrine())->setOwner($owner)->setName('Rifter wing');
        $doctrine->addFit(
            (new FleetDoctrineFit())
                ->setName('Rifter AC')
                ->setEft('[Rifter, Rifter AC]')
                ->setHullTypeId(self::RIFTER)
                ->setHullName('Rifter')
                ->setEntries([['typeId' => self::AUTOCANNON, 'typeName' => '200mm AutoCannon I', 'kind' => 'module']])
                ->setUnresolvedNames([]),
        );
        $this->em->persist($doctrine);

        return $doctrine;
    }

    private function request(User $viewer, string $uri): void
    {
        $this->client->getKernel()->boot();
        $this->client->loginUser($this->em->find(User::class, $viewer->getId()), 'api');
        $this->client->request('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json']);
    }

    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
