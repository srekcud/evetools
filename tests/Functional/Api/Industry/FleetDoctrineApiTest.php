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

#[Group('issue-2219')]
final class FleetDoctrineApiTest extends WebTestCase
{
    use SeedsBoostShipSde;

    private const string DOCTRINES_URI = '/api/industry/doctrines';
    private const int MAXIMUM_EFT_LENGTH = 20_000;

    private const int RIFTER = 587;
    private const int AUTOCANNON = 484;
    private const int EMP_S = 185;
    private const int DAMAGE_CONTROL = 2048;
    private const int WARRIOR_I = 2486;
    private const int NANITE_REPAIR_PASTE = 28668;
    private const int UNREADABLE_MODULE = 9801;

    private const int MINMATAR_FRIGATE = 3330;
    private const int GUNNERY = 3300;
    private const int SMALL_PROJECTILE_TURRET = 3303;
    private const int DRONES = 3436;
    private const int SKILL_WITHOUT_SDE_TYPE = 999_001;

    private const int ARIA_EVE_ID = 2_219_000_011;
    private const int BRANN_EVE_ID = 2_219_000_012;
    private const int CLEO_EVE_ID = 2_219_000_013;

    private const string FIT_A = "[Rifter, Fit A]\n200mm AutoCannon I, EMP S\nWarrior I x5\nNanite Repair Paste x100";
    private const string FIT_B = "[Rifter, Fit B]\nDamage Control II";
    private const string FIT_C = "[Rifter, Fit C]\nDamage Control II\nImaginary Module I";

    private static int $nextEveCharacterId = 2_219_100_001;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $alice;
    private User $bob;
    private ?User $actingUser = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $this->seedFleetDoctrineSde();
        $this->alice = $this->persistUserWithCharacters([
            ['Aria Solberg', self::ARIA_EVE_ID, [self::MINMATAR_FRIGATE => 4, self::GUNNERY => 5, self::SMALL_PROJECTILE_TURRET => 4, self::DRONES => 5, self::SKILL_WITHOUT_SDE_TYPE => 2]],
            ['Brann Holt', self::BRANN_EVE_ID, [self::MINMATAR_FRIGATE => 3, self::GUNNERY => 2, self::SMALL_PROJECTILE_TURRET => 3]],
            ['Cleo Vance', self::CLEO_EVE_ID, null],
        ]);
        $this->bob = $this->persistUserWithCharacters([['Bob Lenoir', self::$nextEveCharacterId++, [self::GUNNERY => 5]]]);
        $this->em->flush();
    }

    public function testPasteWithTwoFitsCreatesADoctrineWithBothFitsAndKeepsTheCargoLineOutOfTheEntries(): void
    {
        $this->actAs($this->alice);

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Rifter wing', 'eft' => self::FIT_A."\n\n".self::FIT_B]);

        self::assertResponseStatusCodeSame(201);
        $created = $this->responseJson();
        self::assertSame('Rifter wing', $created['name']);
        self::assertSame(['Fit A', 'Fit B'], array_column($created['fits'], 'name'));
        self::assertSame([self::RIFTER, 'Rifter', []], [$created['fits'][0]['hullTypeId'], $created['fits'][0]['hullName'], $created['fits'][0]['unresolvedNames']]);
        self::assertSame(
            [[self::AUTOCANNON, '200mm AutoCannon I', 'module'], [self::EMP_S, 'EMP S', 'charge'], [self::WARRIOR_I, 'Warrior I', 'drone']],
            $this->valuesOfEach($created['fits'][0]['entries'], ['typeId', 'typeName', 'kind']),
        );
        self::assertSame(1, $this->doctrineCountOf($this->alice));
        self::assertSame(2, $this->fitCountOfDoctrine($created['id']));
    }

    public function testDoctrineDetailGivesTheRequirementsAndEachPilotWithItsVerdictAndItsGaps(): void
    {
        $this->actAs($this->alice);
        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Rifter wing', 'eft' => self::FIT_A]);
        $doctrineId = $this->responseJson()['id'];

        $this->request('GET', self::DOCTRINES_URI.'/'.$doctrineId);

        self::assertResponseStatusCodeSame(200);
        $fit = $this->responseJson()['fits'][0];
        self::assertSame(
            [
                [self::MINMATAR_FRIGATE, 'Minmatar Frigate', 1],
                [self::GUNNERY, 'Gunnery', 3],
                [self::SMALL_PROJECTILE_TURRET, 'Small Projectile Turret', 1],
                [self::DRONES, 'Drones', 2],
            ],
            $this->valuesOfEach($fit['requirements'], ['skillId', 'skillName', 'level']),
        );
        self::assertSame(
            [
                [self::ARIA_EVE_ID, 'Aria Solberg', 'can_fly'],
                [self::CLEO_EVE_ID, 'Cleo Vance', 'unknown'],
                [self::BRANN_EVE_ID, 'Brann Holt', 'cannot_fly'],
            ],
            $this->valuesOfEach($fit['pilots'], ['characterId', 'characterName', 'verdict']),
        );
        self::assertSame([], $fit['pilots'][0]['gaps']);
        self::assertSame(
            [
                [self::MINMATAR_FRIGATE, 'Minmatar Frigate', 1, null],
                [self::GUNNERY, 'Gunnery', 3, null],
                [self::SMALL_PROJECTILE_TURRET, 'Small Projectile Turret', 1, null],
                [self::DRONES, 'Drones', 2, null],
            ],
            $this->valuesOfEach($fit['pilots'][1]['gaps'], ['skillId', 'skillName', 'requiredLevel', 'heldLevel']),
        );
        self::assertSame(
            [[self::GUNNERY, 'Gunnery', 3, 2], [self::DRONES, 'Drones', 2, 0]],
            $this->valuesOfEach($fit['pilots'][2]['gaps'], ['skillId', 'skillName', 'requiredLevel', 'heldLevel']),
        );
        self::assertSame([1, 1, 1], $this->valuesOf($fit['countByVerdict'], ['can_fly', 'unknown', 'cannot_fly']));
    }

    public function testFitWithAnUnresolvedNameIsUnknownForACoveredPilotAndASkillWithoutSdeNameHasANullName(): void
    {
        $this->actAs($this->alice);
        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Rifter wing', 'eft' => self::FIT_C]);

        self::assertResponseStatusCodeSame(201);
        $fit = $this->responseJson()['fits'][0];
        self::assertSame(['Imaginary Module I'], $fit['unresolvedNames']);
        self::assertSame(
            [[self::MINMATAR_FRIGATE, 'Minmatar Frigate', 1], [self::SKILL_WITHOUT_SDE_TYPE, null, 1]],
            $this->valuesOfEach($fit['requirements'], ['skillId', 'skillName', 'level']),
        );
        self::assertSame(
            [['Aria Solberg', 'unknown'], ['Cleo Vance', 'unknown'], ['Brann Holt', 'cannot_fly']],
            $this->valuesOfEach($fit['pilots'], ['characterName', 'verdict']),
        );
    }

    public function testListGivesTheDoctrinesOfTheUserOnlyWithTheVerdictCountsOfEachFit(): void
    {
        $this->actAs($this->alice);
        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Rifter wing', 'eft' => self::FIT_A."\n\n".self::FIT_C]);
        $this->actAs($this->bob);
        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Bob wing', 'eft' => self::FIT_B]);
        $this->actAs($this->alice);

        $this->request('GET', self::DOCTRINES_URI);

        self::assertResponseStatusCodeSame(200);
        $doctrines = $this->responseJson();
        self::assertSame(['Rifter wing'], array_column($doctrines, 'name'));
        self::assertSame(
            [['Fit A', self::RIFTER, 'Rifter'], ['Fit C', self::RIFTER, 'Rifter']],
            $this->valuesOfEach($doctrines[0]['fits'], ['name', 'hullTypeId', 'hullName']),
        );
        self::assertSame(
            [[1, 1, 1], [0, 2, 1]],
            array_map(fn (array $fit): array => $this->valuesOf($fit['countByVerdict'], ['can_fly', 'unknown', 'cannot_fly']), $doctrines[0]['fits']),
        );
    }

    public function testAddingAPasteAppendsItsFitsToTheDoctrine(): void
    {
        $this->actAs($this->alice);
        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Rifter wing', 'eft' => self::FIT_A]);
        $doctrineId = $this->responseJson()['id'];

        $this->request('POST', self::DOCTRINES_URI.'/'.$doctrineId.'/fits', ['eft' => self::FIT_B."\n\n".self::FIT_C]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['Fit A', 'Fit B', 'Fit C'], array_column($this->responseJson()['fits'], 'name'));
        self::assertSame(3, $this->fitCountOfDoctrine($doctrineId));
    }

    public function testThirtyFirstFitOfADoctrineIsRefusedAndNothingIsAdded(): void
    {
        $doctrine = $this->persistDoctrineOf($this->alice, 'Full wing', 30);
        $this->em->flush();
        $this->actAs($this->alice);

        $this->request('POST', self::DOCTRINES_URI.'/'.$doctrine->getId().'/fits', ['eft' => self::FIT_B]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(30, $this->fitCountOfDoctrine((string) $doctrine->getId()));
    }

    public function testPasteThatWouldTakeTheDoctrineOverThirtyFitsIsRefusedAsAWhole(): void
    {
        $doctrine = $this->persistDoctrineOf($this->alice, 'Almost full wing', 29);
        $this->em->flush();
        $this->actAs($this->alice);

        $this->request('POST', self::DOCTRINES_URI.'/'.$doctrine->getId().'/fits', ['eft' => self::FIT_B."\n\n".self::FIT_C]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(29, $this->fitCountOfDoctrine((string) $doctrine->getId()));
    }

    public function testCreatingADoctrineFromThirtyOneFitsIsRefusedAndNothingIsStored(): void
    {
        $this->actAs($this->alice);
        $paste = implode("\n\n", array_map(static fn (int $number): string => "[Rifter, Fit {$number}]\nDamage Control II", range(1, 31)));

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Too many fits', 'eft' => $paste]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->doctrineCountOf($this->alice));
    }

    public function testFiftyFirstDoctrineOfAUserIsRefused(): void
    {
        for ($number = 1; $number <= 50; ++$number) {
            $this->persistDoctrineOf($this->alice, "Wing {$number}", 1);
        }
        $this->em->flush();
        $this->actAs($this->alice);

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Wing 51', 'eft' => self::FIT_B]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(50, $this->doctrineCountOf($this->alice));
    }

    public function testDeletingAFitKeepsTheOthersAndDeletingTheLastOneIsRefused(): void
    {
        $this->actAs($this->alice);
        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Rifter wing', 'eft' => self::FIT_A."\n\n".self::FIT_B]);
        $created = $this->responseJson();
        $doctrineId = $created['id'];
        [$fitAId, $fitBId] = array_column($created['fits'], 'id');

        $this->request('DELETE', self::DOCTRINES_URI.'/'.$doctrineId.'/fits/'.$fitAId);
        self::assertResponseStatusCodeSame(204);
        $this->request('GET', self::DOCTRINES_URI.'/'.$doctrineId);
        self::assertSame(['Fit B'], array_column($this->responseJson()['fits'], 'name'));

        $this->request('DELETE', self::DOCTRINES_URI.'/'.$doctrineId.'/fits/'.$fitBId);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->fitCountOfDoctrine($doctrineId));
    }

    public function testDeletingADoctrineDeletesItsFitsAndLeavesTheDoctrineOfAnotherUser(): void
    {
        $this->actAs($this->bob);
        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Bob wing', 'eft' => self::FIT_B]);
        $bobDoctrineId = $this->responseJson()['id'];
        $this->actAs($this->alice);
        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Rifter wing', 'eft' => self::FIT_A."\n\n".self::FIT_B]);
        $doctrineId = $this->responseJson()['id'];

        $this->request('DELETE', self::DOCTRINES_URI.'/'.$doctrineId);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([0, 0, 1, 1], [$this->doctrineCountOf($this->alice), $this->fitCountOfDoctrine($doctrineId), $this->doctrineCountOf($this->bob), $this->fitCountOfDoctrine($bobDoctrineId)]);
    }

    public function testDoctrineWhoseDogmaCannotBeReadIsNeverServedWithAVerdictButCanStillBeDeleted(): void
    {
        $doctrine = $this->persistDoctrineOf($this->alice, 'Broken wing', 1, [['typeId' => self::UNREADABLE_MODULE, 'typeName' => 'Unreadable Module I', 'kind' => 'module']]);
        $this->em->flush();
        $this->actAs($this->alice);

        $this->request('GET', self::DOCTRINES_URI.'/'.$doctrine->getId());
        self::assertResponseStatusCodeSame(500);

        $this->request('DELETE', self::DOCTRINES_URI.'/'.$doctrine->getId());
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->doctrineCountOf($this->alice));
    }

    public function testDoctrineOfAnotherUserIsNotFoundOnEveryRouteAndStaysIntact(): void
    {
        $this->actAs($this->bob);
        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Bob wing', 'eft' => self::FIT_A."\n\n".self::FIT_B]);
        $bobDoctrine = $this->responseJson();
        $doctrineUri = self::DOCTRINES_URI.'/'.$bobDoctrine['id'];
        $this->actAs($this->alice);

        $statuses = [];
        $this->request('GET', $doctrineUri);
        $statuses['read'] = $this->client->getResponse()->getStatusCode();
        $this->request('POST', $doctrineUri.'/fits', ['eft' => self::FIT_C]);
        $statuses['add fits'] = $this->client->getResponse()->getStatusCode();
        $this->request('DELETE', $doctrineUri.'/fits/'.$bobDoctrine['fits'][0]['id']);
        $statuses['delete fit'] = $this->client->getResponse()->getStatusCode();
        $this->request('DELETE', $doctrineUri);
        $statuses['delete doctrine'] = $this->client->getResponse()->getStatusCode();

        self::assertSame(['read' => 404, 'add fits' => 404, 'delete fit' => 404, 'delete doctrine' => 404], $statuses);
        self::assertSame([1, 2], [$this->doctrineCountOf($this->bob), $this->fitCountOfDoctrine($bobDoctrine['id'])]);
    }

    public function testUnknownOrMalformedDoctrineIdIsNotFound(): void
    {
        $this->actAs($this->alice);

        $this->request('GET', self::DOCTRINES_URI.'/018f0000-0000-7000-8000-000000002219');
        self::assertResponseStatusCodeSame(404);

        $this->request('GET', self::DOCTRINES_URI.'/not-a-uuid');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnauthenticatedRequestIsRefused(): void
    {
        $this->request('GET', self::DOCTRINES_URI);

        self::assertResponseStatusCodeSame(401);
    }

    public function testEmptyNameOrANameOfMoreThanEightyCharactersIsRefusedAndEightyIsAccepted(): void
    {
        $this->actAs($this->alice);

        $this->request('POST', self::DOCTRINES_URI, ['name' => '', 'eft' => self::FIT_B]);
        self::assertResponseStatusCodeSame(422);

        $this->request('POST', self::DOCTRINES_URI, ['name' => str_repeat('n', 81), 'eft' => self::FIT_B]);
        self::assertResponseStatusCodeSame(422);

        $this->request('POST', self::DOCTRINES_URI, ['name' => str_repeat('n', 80), 'eft' => self::FIT_B]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(1, $this->doctrineCountOf($this->alice));
    }

    public function testBodyWithoutANameOrWithoutTheEftIsRefusedAsUnprocessable(): void
    {
        $doctrine = $this->persistDoctrineOf($this->alice, 'Rifter wing', 1);
        $this->em->flush();
        $this->actAs($this->alice);

        $this->request('POST', self::DOCTRINES_URI, ['eft' => self::FIT_B]);
        self::assertResponseStatusCodeSame(422);

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'No paste']);
        self::assertResponseStatusCodeSame(422);

        $this->request('POST', self::DOCTRINES_URI, new \stdClass());
        self::assertResponseStatusCodeSame(422);

        $this->request('POST', self::DOCTRINES_URI.'/'.$doctrine->getId().'/fits', new \stdClass());
        self::assertResponseStatusCodeSame(422);
    }

    public function testPasteWithoutAHeaderOrOfAnUnknownOrNonShipHullIsRefusedAndNothingIsStored(): void
    {
        $this->actAs($this->alice);

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'No header', 'eft' => "Damage Control II\nWarrior I x5"]);
        self::assertResponseStatusCodeSame(422);

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Unknown hull', 'eft' => self::FIT_B."\n\n[Nonexistent Hull, Fit X]\nDamage Control II"]);
        self::assertResponseStatusCodeSame(422);

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Module as hull', 'eft' => "[Damage Control II, Fit X]\nDamage Control II"]);
        self::assertResponseStatusCodeSame(422);

        self::assertSame(0, $this->doctrineCountOf($this->alice));
    }

    public function testPasteOfMoreThanTwentyThousandCharactersIsRefusedAndTwentyThousandIsAccepted(): void
    {
        $this->actAs($this->alice);

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Exact size', 'eft' => str_pad(self::FIT_B, self::MAXIMUM_EFT_LENGTH)]);
        self::assertResponseStatusCodeSame(201);

        $this->request('POST', self::DOCTRINES_URI, ['name' => 'Too long', 'eft' => str_pad(self::FIT_B, self::MAXIMUM_EFT_LENGTH + 1)]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->doctrineCountOf($this->alice));
    }

    private function seedFleetDoctrineSde(): void
    {
        $ships = $this->sdeCategory($this->em, 6, 'Ship');
        $modules = $this->sdeCategory($this->em, 7, 'Module');
        $charges = $this->sdeCategory($this->em, 8, 'Charge');
        $drones = $this->sdeCategory($this->em, 18, 'Drone');
        $skills = $this->sdeCategory($this->em, 16, 'Skill');
        $frigates = $this->sdeGroup($this->em, 25, 'Frigate', $ships);
        $projectileWeapons = $this->sdeGroup($this->em, 55, 'Projectile Weapon', $modules);
        $damageControls = $this->sdeGroup($this->em, 60, 'Damage Control', $modules);
        $projectileAmmo = $this->sdeGroup($this->em, 83, 'Projectile Ammo', $charges);
        $repairPaste = $this->sdeGroup($this->em, 1010, 'Repair Paste', $charges);
        $combatDrones = $this->sdeGroup($this->em, 100, 'Combat Drone', $drones);
        $skillGroup = $this->sdeGroup($this->em, 255, 'Gunnery', $skills);

        $this->sdeType($this->em, self::RIFTER, 'Rifter', $frigates);
        $this->sdeType($this->em, self::AUTOCANNON, '200mm AutoCannon I', $projectileWeapons);
        $this->sdeType($this->em, self::DAMAGE_CONTROL, 'Damage Control II', $damageControls);
        $this->sdeType($this->em, self::UNREADABLE_MODULE, 'Unreadable Module I', $damageControls);
        $this->sdeType($this->em, self::EMP_S, 'EMP S', $projectileAmmo);
        $this->sdeType($this->em, self::NANITE_REPAIR_PASTE, 'Nanite Repair Paste', $repairPaste);
        $this->sdeType($this->em, self::WARRIOR_I, 'Warrior I', $combatDrones);
        $this->sdeType($this->em, self::MINMATAR_FRIGATE, 'Minmatar Frigate', $skillGroup);
        $this->sdeType($this->em, self::GUNNERY, 'Gunnery', $skillGroup);
        $this->sdeType($this->em, self::SMALL_PROJECTILE_TURRET, 'Small Projectile Turret', $skillGroup);
        $this->sdeType($this->em, self::DRONES, 'Drones', $skillGroup);

        $this->requireSkills(self::RIFTER, [[self::MINMATAR_FRIGATE, 1]]);
        $this->requireSkills(self::AUTOCANNON, [[self::GUNNERY, 3], [self::SMALL_PROJECTILE_TURRET, 1]]);
        $this->requireSkills(self::EMP_S, [[self::GUNNERY, 1]]);
        $this->requireSkills(self::WARRIOR_I, [[self::DRONES, 2]]);
        $this->requireSkills(self::DAMAGE_CONTROL, [[self::SKILL_WITHOUT_SDE_TYPE, 1]]);
        $this->em->persist((new DgmTypeAttribute())->setTypeId(self::UNREADABLE_MODULE)->setAttributeId(182)->setValueInt(null));
    }

    private function requireSkills(int $typeId, array $skillsWithLevels): void
    {
        $skillAttributes = [182 => 277, 183 => 278, 184 => 279];
        foreach ($skillsWithLevels as $index => [$skillId, $level]) {
            $skillAttribute = array_keys($skillAttributes)[$index];
            $this->em->persist((new DgmTypeAttribute())->setTypeId($typeId)->setAttributeId($skillAttribute)->setValueInt($skillId));
            $this->em->persist((new DgmTypeAttribute())->setTypeId($typeId)->setAttributeId($skillAttributes[$skillAttribute])->setValueInt($level));
        }
    }

    private function persistUserWithCharacters(array $characters): User
    {
        $user = new User();
        foreach ($characters as [$name, $eveCharacterId, $levelsBySkillId]) {
            $character = (new Character())
                ->setEveCharacterId($eveCharacterId)
                ->setName($name)
                ->setCorporationId(98_219_001)
                ->setCorporationName('Corporation 98219001');
            if (null !== $levelsBySkillId) {
                $character->setAllSkillsSyncedAt(new \DateTimeImmutable('2027-01-01T08:00:00+00:00'));
            }
            $user->addCharacter($character);
            $this->em->persist($character);
            foreach ($levelsBySkillId ?? [] as $skillId => $level) {
                $this->em->persist((new CachedCharacterSkill())->setCharacter($character)->setSkillId($skillId)->setLevel($level)->setCachedAt(new \DateTimeImmutable('2027-01-01T08:00:00+00:00')));
            }
        }
        $user->setMainCharacter($user->getCharacters()->first());
        $this->em->persist($user);

        return $user;
    }

    private function persistDoctrineOf(User $owner, string $name, int $fitCount, array $entries = []): FleetDoctrine
    {
        $doctrine = (new FleetDoctrine())->setOwner($owner)->setName($name);
        for ($number = 1; $number <= $fitCount; ++$number) {
            $doctrine->addFit(
                (new FleetDoctrineFit())
                    ->setName("Stored fit {$number}")
                    ->setEft("[Rifter, Stored fit {$number}]")
                    ->setHullTypeId(self::RIFTER)
                    ->setHullName('Rifter')
                    ->setEntries($entries)
                    ->setUnresolvedNames([]),
            );
        }
        $this->em->persist($doctrine);

        return $doctrine;
    }

    private function doctrineCountOf(User $owner): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM fleet_doctrines WHERE owner_id = ?', [(string) $owner->getId()]);
    }

    private function fitCountOfDoctrine(string $doctrineId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM fleet_doctrine_fits WHERE doctrine_id = ?', [$doctrineId]);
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
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR),
        );
    }

    private function valuesOf(array $row, array $keys): array
    {
        $values = [];
        foreach ($keys as $key) {
            self::assertArrayHasKey($key, $row);
            $values[] = $row[$key];
        }

        return $values;
    }

    private function valuesOfEach(array $rows, array $keys): array
    {
        return array_map(fn (array $row): array => $this->valuesOf($row, $keys), $rows);
    }

    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
