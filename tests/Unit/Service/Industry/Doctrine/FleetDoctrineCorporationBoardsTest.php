<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Doctrine;

use App\Entity\Character;
use App\Entity\FleetDoctrine;
use App\Entity\FleetDoctrineFit;
use App\Entity\User;
use App\Industry\Application\TypeSkillRequirements;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CharacterRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Doctrine\FleetDoctrineCorporationBoards;
use App\Service\Industry\Doctrine\FleetDoctrinePilots;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(FleetDoctrineCorporationBoards::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2249')]
final class FleetDoctrineCorporationBoardsTest extends TestCase
{
    private const int RIFTER = 587;
    private const int MINMATAR_FRIGATE = 3330;
    private const int CORPORATION = 98_249_001;
    private const int OTHER_CORPORATION = 98_249_002;
    private const int NPC_CORPORATION = 1_000_002;

    public function testOneBoardPerPlayerCorporationOfTheViewerInCorporationIdOrderWithTheSharingCharactersOfEach(): void
    {
        $viewer = $this->userWith([
            $this->character('Far Alt', 3, self::OTHER_CORPORATION, 'Other Corp'),
            $this->character('Home Main', 1, self::CORPORATION, 'Home Corp'),
        ]);
        $boards = $this->boards([
            $this->character('Able', 10, self::CORPORATION, 'Home Corp'),
            $this->character('Neighbour', 11, self::OTHER_CORPORATION, 'Other Corp'),
            $this->character('Baker', 12, self::CORPORATION, 'Home Corp'),
        ]);

        $result = $boards->of($this->doctrine($viewer), $viewer);

        self::assertSame([self::CORPORATION, self::OTHER_CORPORATION], array_map(static fn ($board): int => $board->corporationId, $result));
        self::assertSame(['Home Corp', 'Other Corp'], array_map(static fn ($board): string => $board->corporationName, $result));
        self::assertSame(['Able', 'Baker'], array_column($result[0]->reports[0]->pilots, 'characterName'));
        self::assertSame(['Neighbour'], array_column($result[1]->reports[0]->pilots, 'characterName'));
    }

    public function testACorporationWhereNobodySharesStillHasABoardWithEmptyFits(): void
    {
        $viewer = $this->userWith([$this->character('Home Main', 1, self::CORPORATION, 'Home Corp')]);

        $result = $this->boards([])->of($this->doctrine($viewer), $viewer);

        self::assertCount(1, $result);
        self::assertSame([], $result[0]->reports[0]->pilots);
    }

    public function testNpcCorporationsAndCharactersWithAnInvalidTokenGiveNoBoard(): void
    {
        $revoked = $this->character('Revoked', 2, self::OTHER_CORPORATION, 'Other Corp');
        $revoked->markAuthInvalid();
        $viewer = $this->userWith([$this->character('Lone Wolf', 1, self::NPC_CORPORATION, 'NPC Corp'), $revoked]);

        self::assertSame([], $this->boards([])->of($this->doctrine($viewer), $viewer));
    }

    public function testTheRepositoryIsAskedOnlyForTheCorporationsOfTheViewer(): void
    {
        $viewer = $this->userWith([$this->character('Home Main', 1, self::CORPORATION, 'Home Corp')]);
        $repository = $this->createMock(CharacterRepository::class);
        $repository->expects(self::once())->method('findSharingSkillsInCorporations')->with([self::CORPORATION])->willReturn([]);

        $this->boards([], $repository)->of($this->doctrine($viewer), $viewer);
    }

    private function boards(array $sharingCharacters, ?CharacterRepository $repository = null): FleetDoctrineCorporationBoards
    {
        if (null === $repository) {
            $repository = $this->createStub(CharacterRepository::class);
            $repository->method('findSharingSkillsInCorporations')->willReturnCallback(
                static fn (array $corporationIds): array => array_values(array_filter(
                    $sharingCharacters,
                    static fn (Character $character): bool => \in_array($character->getCorporationId(), $corporationIds, true),
                )),
            );
        }

        $requirements = new class implements TypeSkillRequirements {
            public function of(int $typeId): array
            {
                return [['skillId' => 3330, 'level' => 1]];
            }
        };
        $skills = $this->createStub(CachedCharacterSkillRepository::class);
        $skills->method('findLevelsByEveCharacterIds')->willReturn([]);
        $types = $this->createStub(InvTypeRepository::class);
        $types->method('findNamesByTypeIds')->willReturn([self::MINMATAR_FRIGATE => 'Minmatar Frigate']);

        return new FleetDoctrineCorporationBoards($repository, new FleetDoctrinePilots($requirements, $skills, $types));
    }

    private function userWith(array $characters): User
    {
        $user = new User();
        foreach ($characters as $character) {
            $user->addCharacter($character);
        }

        return $user;
    }

    private function character(string $name, int $eveCharacterId, int $corporationId, string $corporationName): Character
    {
        return (new Character())
            ->setName($name)
            ->setEveCharacterId($eveCharacterId)
            ->setCorporationId($corporationId)
            ->setCorporationName($corporationName)
            ->setAllSkillsSyncedAt(new \DateTimeImmutable('2027-01-01T08:00:00+00:00'));
    }

    private function doctrine(User $owner): FleetDoctrine
    {
        return (new FleetDoctrine())->setOwner($owner)->setName('Wing')->addFit(
            (new FleetDoctrineFit())->setName('Fit A')->setHullTypeId(self::RIFTER)->setHullName('Rifter')->setEft('[Rifter, Fit A]')->setEntries([])->setUnresolvedNames([]),
        );
    }
}
