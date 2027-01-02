<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Doctrine;

use App\Entity\Character;
use App\Entity\FleetDoctrine;
use App\Entity\FleetDoctrineFit;
use App\Entity\User;
use App\Industry\Application\TypeSkillRequirements;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Doctrine\FleetDoctrinePilots;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(FleetDoctrinePilots::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2219')]
final class FleetDoctrinePilotsTest extends TestCase
{
    private const int RIFTER = 587;
    private const int MERLIN = 603;
    private const int AUTOCANNON = 484;
    private const int EMP_S = 185;
    private const int DAMAGE_CONTROL = 2048;
    private const int WARRIOR_I = 2486;

    private const int MINMATAR_FRIGATE = 3330;
    private const int GUNNERY = 3300;
    private const int SMALL_PROJECTILE_TURRET = 3303;
    private const int DRONES = 3436;
    private const int SKILL_WITHOUT_SDE_NAME = 9_900_001;

    private const int ZED = 2_219_000_001;
    private const int CAL = 2_219_000_002;
    private const int ADAM = 2_219_000_003;
    private const int BEA = 2_219_000_004;

    private const array REQUIREMENTS_BY_TYPE = [
        self::RIFTER => [['skillId' => self::MINMATAR_FRIGATE, 'level' => 1]],
        self::MERLIN => [['skillId' => self::MINMATAR_FRIGATE, 'level' => 1]],
        self::AUTOCANNON => [['skillId' => self::GUNNERY, 'level' => 3], ['skillId' => self::SMALL_PROJECTILE_TURRET, 'level' => 2]],
        self::EMP_S => [['skillId' => self::GUNNERY, 'level' => 1]],
        self::DAMAGE_CONTROL => [['skillId' => self::SKILL_WITHOUT_SDE_NAME, 'level' => 2]],
        self::WARRIOR_I => [['skillId' => self::DRONES, 'level' => 2]],
    ];

    private const array SKILL_NAMES = [
        self::MINMATAR_FRIGATE => 'Minmatar Frigate',
        self::GUNNERY => 'Gunnery',
        self::SMALL_PROJECTILE_TURRET => 'Small Projectile Turret',
        self::DRONES => 'Drones',
    ];

    private const array CACHED_LEVELS_BY_EVE_CHARACTER_ID = [
        self::ZED => [self::MINMATAR_FRIGATE => 4, self::GUNNERY => 5, self::SMALL_PROJECTILE_TURRET => 5, self::SKILL_WITHOUT_SDE_NAME => 3, self::DRONES => 5],
        self::CAL => [self::MINMATAR_FRIGATE => 1, self::GUNNERY => 3, self::SMALL_PROJECTILE_TURRET => 2, self::SKILL_WITHOUT_SDE_NAME => 2, self::DRONES => 2],
        self::ADAM => [self::GUNNERY => 5],
        self::BEA => [self::MINMATAR_FRIGATE => 1, self::GUNNERY => 2, self::SMALL_PROJECTILE_TURRET => 2, self::SKILL_WITHOUT_SDE_NAME => 2],
    ];

    public function testFitRequirementsAreTheHighestLevelAskedByTheHullEachModuleTheChargeAndTheDrone(): void
    {
        $doctrine = $this->doctrineOf([$this->fit('Fit A', self::RIFTER, [self::AUTOCANNON, self::EMP_S, self::DAMAGE_CONTROL, self::WARRIOR_I, self::AUTOCANNON])], $this->pilots());

        $reports = $this->pilotsReader()->reportsOf($doctrine);

        self::assertCount(1, $reports);
        self::assertSame(
            [
                ['skillId' => self::MINMATAR_FRIGATE, 'skillName' => 'Minmatar Frigate', 'level' => 1],
                ['skillId' => self::GUNNERY, 'skillName' => 'Gunnery', 'level' => 3],
                ['skillId' => self::SMALL_PROJECTILE_TURRET, 'skillName' => 'Small Projectile Turret', 'level' => 2],
                ['skillId' => self::SKILL_WITHOUT_SDE_NAME, 'skillName' => null, 'level' => 2],
                ['skillId' => self::DRONES, 'skillName' => 'Drones', 'level' => 2],
            ],
            $reports[0]->requirements,
        );
    }

    public function testPilotsAreSortedCanFlyThenUnknownThenCannotFlyThenByCharacterName(): void
    {
        $fit = $this->fit('Fit A', self::RIFTER, [self::AUTOCANNON, self::EMP_S, self::DAMAGE_CONTROL, self::WARRIOR_I]);

        $report = $this->pilotsReader()->reportsOf($this->doctrineOf([$fit], $this->pilots()))[0];

        self::assertSame($fit, $report->fit);
        self::assertSame(
            [['Cal', 'can_fly'], ['Zed', 'can_fly'], ['Adam', 'unknown'], ['Bea', 'cannot_fly']],
            array_map(static fn (array $pilot): array => [$pilot['characterName'], $pilot['verdict']], $report->pilots),
        );
        self::assertSame(['can_fly' => 2, 'unknown' => 1, 'cannot_fly' => 1], $report->countByVerdict);
    }

    public function testCharacterBelowTheRequiredLevelOrWithoutTheSkillHasAKnownGapForEach(): void
    {
        $fit = $this->fit('Fit A', self::RIFTER, [self::AUTOCANNON, self::EMP_S, self::DAMAGE_CONTROL, self::WARRIOR_I]);

        $report = $this->pilotsReader()->reportsOf($this->doctrineOf([$fit], $this->pilots()))[0];

        self::assertSame(
            [
                'characterId' => self::BEA,
                'characterName' => 'Bea',
                'verdict' => 'cannot_fly',
                'gaps' => [
                    ['skillId' => self::GUNNERY, 'skillName' => 'Gunnery', 'requiredLevel' => 3, 'heldLevel' => 2],
                    ['skillId' => self::DRONES, 'skillName' => 'Drones', 'requiredLevel' => 2, 'heldLevel' => 0],
                ],
            ],
            $report->pilots[3],
        );
    }

    public function testCharacterWithoutSynchronisationMarkerIsUnknownOnEveryRequirementEvenWithACachedLine(): void
    {
        $fit = $this->fit('Fit A', self::RIFTER, [self::AUTOCANNON, self::DAMAGE_CONTROL]);

        $report = $this->pilotsReader()->reportsOf($this->doctrineOf([$fit], $this->pilots()))[0];

        self::assertSame(
            [
                'characterId' => self::ADAM,
                'characterName' => 'Adam',
                'verdict' => 'unknown',
                'gaps' => [
                    ['skillId' => self::MINMATAR_FRIGATE, 'skillName' => 'Minmatar Frigate', 'requiredLevel' => 1, 'heldLevel' => null],
                    ['skillId' => self::GUNNERY, 'skillName' => 'Gunnery', 'requiredLevel' => 3, 'heldLevel' => null],
                    ['skillId' => self::SMALL_PROJECTILE_TURRET, 'skillName' => 'Small Projectile Turret', 'requiredLevel' => 2, 'heldLevel' => null],
                    ['skillId' => self::SKILL_WITHOUT_SDE_NAME, 'skillName' => null, 'requiredLevel' => 2, 'heldLevel' => null],
                ],
            ],
            $report->pilots[2],
        );
    }

    public function testFitWithUnresolvedNamesIsUnknownForACoveredCharacterAndStillCannotFlyForACharacterWithAKnownGap(): void
    {
        $fit = $this->fit('Fit B', self::MERLIN, [], ['Imaginary Module I']);
        $lackingFrigate = $this->pilot('Dov', 2_219_000_005, true);

        $report = $this->pilotsReader(self::CACHED_LEVELS_BY_EVE_CHARACTER_ID + [2_219_000_005 => [self::GUNNERY => 5]])
            ->reportsOf($this->doctrineOf([$fit], [$this->pilot('Zed', self::ZED, true), $lackingFrigate]))[0];

        self::assertSame(
            [['Zed', 'unknown'], ['Dov', 'cannot_fly']],
            array_map(static fn (array $pilot): array => [$pilot['characterName'], $pilot['verdict']], $report->pilots),
        );
    }

    public function testFitWhoseTypesAskForNoSkillCanBeFlownByACharacterNeverSynchronised(): void
    {
        $fit = $this->fit('Fit C', 9_999_999, []);

        $report = $this->pilotsReader()->reportsOf($this->doctrineOf([$fit], [$this->pilot('Adam', self::ADAM, false)]))[0];

        self::assertSame([], $report->requirements);
        self::assertSame([['characterId' => self::ADAM, 'characterName' => 'Adam', 'verdict' => 'can_fly', 'gaps' => []]], $report->pilots);
        self::assertSame(['can_fly' => 1, 'unknown' => 0, 'cannot_fly' => 0], $report->countByVerdict);
    }

    public function testDoctrineOfAnOwnerWithoutCharacterHasNoPilotAndZeroCounts(): void
    {
        $report = $this->pilotsReader()->reportsOf($this->doctrineOf([$this->fit('Fit A', self::RIFTER, [self::AUTOCANNON])], []))[0];

        self::assertSame([], $report->pilots);
        self::assertSame(['can_fly' => 0, 'unknown' => 0, 'cannot_fly' => 0], $report->countByVerdict);
    }

    public function testOneReportPerFitInTheOrderOfTheDoctrine(): void
    {
        $doctrine = $this->doctrineOf(
            [$this->fit('Fit A', self::RIFTER, [self::AUTOCANNON]), $this->fit('Fit B', self::MERLIN, [self::WARRIOR_I])],
            [$this->pilot('Bea', self::BEA, true)],
        );

        $reports = $this->pilotsReader()->reportsOf($doctrine);

        self::assertSame(['Fit A', 'Fit B'], array_map(static fn ($report): string => $report->fit->getName(), $reports));
        self::assertSame(['cannot_fly', 'cannot_fly'], array_map(static fn ($report): string => $report->pilots[0]['verdict'], $reports));
    }

    #[Group('issue-2249')]
    public function testReportsForCharactersJudgeTheGivenCharactersAndNotTheOnesOfTheDoctrineOwner(): void
    {
        $doctrine = $this->doctrineOf([$this->fit('Fit A', self::RIFTER, [self::AUTOCANNON])], [$this->pilot('Zed', self::ZED, true)]);

        $reports = $this->pilotsReader()->reportsForCharacters($doctrine, [$this->pilot('Cal', self::CAL, true), $this->pilot('Adam', self::ADAM, false)]);

        self::assertSame(['Cal', 'Adam'], array_column($reports[0]->pilots, 'characterName'));
        self::assertSame(['can_fly', 'unknown'], array_column($reports[0]->pilots, 'verdict'));
        self::assertSame(['can_fly' => 1, 'unknown' => 1, 'cannot_fly' => 0], $reports[0]->countByVerdict);
    }

    #[Group('issue-2249')]
    public function testReportsForNoCharacterGiveEachFitZeroCounts(): void
    {
        $doctrine = $this->doctrineOf([$this->fit('Fit A', self::RIFTER, [self::AUTOCANNON]), $this->fit('Fit B', self::MERLIN, [])], [$this->pilot('Zed', self::ZED, true)]);

        $reports = $this->pilotsReader()->reportsForCharacters($doctrine, []);

        self::assertSame([[], []], array_map(static fn ($report): array => $report->pilots, $reports));
        self::assertSame(['can_fly' => 0, 'unknown' => 0, 'cannot_fly' => 0], $reports[1]->countByVerdict);
    }

    public function testUnreadableRequirementsOfATypeRaiseInsteadOfInventingAVerdict(): void
    {
        $reader = new FleetDoctrinePilots(
            new class implements TypeSkillRequirements {
                public function of(int $typeId): array
                {
                    throw new \UnexpectedValueException(sprintf('Dogma attribute 182 of type %d has no value.', $typeId));
                }
            },
            $this->createStub(CachedCharacterSkillRepository::class),
            $this->createStub(InvTypeRepository::class),
        );

        $this->expectException(\UnexpectedValueException::class);

        $reader->reportsOf($this->doctrineOf([$this->fit('Fit A', self::RIFTER, [self::AUTOCANNON])], $this->pilots()));
    }

    private function pilotsReader(array $cachedLevelsByEveCharacterId = self::CACHED_LEVELS_BY_EVE_CHARACTER_ID): FleetDoctrinePilots
    {
        $requirements = new class(self::REQUIREMENTS_BY_TYPE) implements TypeSkillRequirements {
            public function __construct(private readonly array $requirementsByType)
            {
            }

            public function of(int $typeId): array
            {
                return $this->requirementsByType[$typeId] ?? [];
            }
        };

        $skills = $this->createStub(CachedCharacterSkillRepository::class);
        $skills->method('findLevelsByEveCharacterIds')->willReturnCallback(
            static fn (array $eveCharacterIds): array => array_intersect_key($cachedLevelsByEveCharacterId, array_flip($eveCharacterIds)),
        );

        $types = $this->createStub(InvTypeRepository::class);
        $types->method('findNamesByTypeIds')->willReturnCallback(
            static fn (array $typeIds): array => array_intersect_key(self::SKILL_NAMES, array_flip($typeIds)),
        );

        return new FleetDoctrinePilots($requirements, $skills, $types);
    }

    private function doctrineOf(array $fits, array $characters): FleetDoctrine
    {
        $owner = new User();
        foreach ($characters as $character) {
            $owner->addCharacter($character);
        }

        $doctrine = (new FleetDoctrine())->setOwner($owner)->setName('Doctrine');
        foreach ($fits as $fit) {
            $doctrine->addFit($fit);
        }

        return $doctrine;
    }

    private function pilots(): array
    {
        return [
            $this->pilot('Zed', self::ZED, true),
            $this->pilot('Bea', self::BEA, true),
            $this->pilot('Adam', self::ADAM, false),
            $this->pilot('Cal', self::CAL, true),
        ];
    }

    private function pilot(string $name, int $eveCharacterId, bool $skillsSynchronised): Character
    {
        $character = (new Character())->setName($name)->setEveCharacterId($eveCharacterId);
        if ($skillsSynchronised) {
            $character->setAllSkillsSyncedAt(new \DateTimeImmutable('2027-01-01T08:00:00+00:00'));
        }

        return $character;
    }

    private function fit(string $name, int $hullTypeId, array $entryTypeIds, array $unresolvedNames = []): FleetDoctrineFit
    {
        return (new FleetDoctrineFit())
            ->setName($name)
            ->setHullTypeId($hullTypeId)
            ->setHullName('Hull '.$hullTypeId)
            ->setEft('[Hull, '.$name.']')
            ->setEntries(array_map(static fn (int $typeId): array => ['typeId' => $typeId, 'typeName' => 'Type '.$typeId, 'kind' => 'module'], $entryTypeIds))
            ->setUnresolvedNames($unresolvedNames);
    }
}
