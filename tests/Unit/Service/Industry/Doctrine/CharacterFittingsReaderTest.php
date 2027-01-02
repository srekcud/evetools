<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Doctrine;

use App\Dto\CharacterFitting;
use App\Dto\CharacterFittingItem;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Repository\Sde\InvTypeRepository;
use App\Service\ESI\CharacterFittingsService;
use App\Service\Industry\Doctrine\CharacterFittingsReader;
use App\Service\Industry\Doctrine\CharacterFittingsReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CharacterFittingsReader::class)]
#[CoversClass(CharacterFittingsReport::class)]
#[Group('issue-2219')]
final class CharacterFittingsReaderTest extends TestCase
{
    private const string FITTINGS_SCOPE = 'esi-fittings.read_fittings.v1';

    private const int ARIA_EVE_ID = 2_219_000_031;
    private const int BRANN_EVE_ID = 2_219_000_032;
    private const int CLEO_EVE_ID = 2_219_000_033;

    private const int RIFTER = 587;
    private const int MERLIN = 603;
    private const int DAMAGE_CONTROL = 2048;
    private const int AUTOCANNON = 484;
    private const int EMP_S = 185;
    private const int WARRIOR_I = 2486;
    private const int NANITE_REPAIR_PASTE = 28668;
    private const int TYPE_ABSENT_FROM_SDE = 999_999;
    private const int HULL_ABSENT_FROM_SDE = 999_998;

    public function testCharacterWithoutTokenOrWithAnInvalidAuthorizationOrWithoutTheScopeIsNotReadAndSaysWhy(): void
    {
        $fittingsService = $this->createMock(CharacterFittingsService::class);
        $fittingsService->expects(self::never())->method('getFittings');
        $user = $this->userOf([
            $this->character('Aria Solberg', self::ARIA_EVE_ID, null),
            $this->character('Brann Holt', self::BRANN_EVE_ID, [self::FITTINGS_SCOPE], authValid: false),
            $this->character('Cleo Vance', self::CLEO_EVE_ID, ['esi-skills.read_skills.v1']),
        ]);

        $reports = (new CharacterFittingsReader($fittingsService, $this->typeRepository()))->of($user);

        self::assertSame(
            [
                [self::ARIA_EVE_ID, 'Aria Solberg', 'missing_token', []],
                [self::BRANN_EVE_ID, 'Brann Holt', 'authentication_required', []],
                [self::CLEO_EVE_ID, 'Cleo Vance', 'missing_scope', []],
            ],
            $this->summaryOf($reports),
        );
    }

    public function testEsiFailureOfOneCharacterDoesNotStopTheReadingOfTheOther(): void
    {
        $user = $this->userOf([
            $this->character('Aria Solberg', self::ARIA_EVE_ID, [self::FITTINGS_SCOPE]),
            $this->character('Brann Holt', self::BRANN_EVE_ID, [self::FITTINGS_SCOPE]),
        ]);
        $fittingsService = $this->serviceAnswering([
            self::ARIA_EVE_ID => new EsiApiException('ESI is down', 503),
            self::BRANN_EVE_ID => [new CharacterFitting(7_219_101, 'Rifter brawl', self::RIFTER, [new CharacterFittingItem(self::DAMAGE_CONTROL, 'LoSlot0', 1)])],
        ]);

        $reports = (new CharacterFittingsReader($fittingsService, $this->typeRepository()))->of($user);

        self::assertSame(
            [
                [self::ARIA_EVE_ID, 'Aria Solberg', 'esi_unavailable', []],
                [self::BRANN_EVE_ID, 'Brann Holt', 'read', [7_219_101]],
            ],
            $this->summaryOf($reports),
        );
    }

    public function testEsiErrorBudgetExhaustedIsReportedAsRateLimited(): void
    {
        $user = $this->userOf([$this->character('Aria Solberg', self::ARIA_EVE_ID, [self::FITTINGS_SCOPE])]);
        $fittingsService = $this->serviceAnswering([self::ARIA_EVE_ID => new EsiApiException('Error limit reached', 420)]);

        $reports = (new CharacterFittingsReader($fittingsService, $this->typeRepository()))->of($user);

        self::assertSame([[self::ARIA_EVE_ID, 'Aria Solberg', 'esi_rate_limited', []]], $this->summaryOf($reports));
    }

    public function testCharacterReadWithoutAnySavedFittingIsReadWithAnEmptyList(): void
    {
        $user = $this->userOf([$this->character('Aria Solberg', self::ARIA_EVE_ID, [self::FITTINGS_SCOPE])]);

        $reports = (new CharacterFittingsReader($this->serviceAnswering([self::ARIA_EVE_ID => []]), $this->typeRepository()))->of($user);

        self::assertSame([[self::ARIA_EVE_ID, 'Aria Solberg', 'read', []]], $this->summaryOf($reports));
    }

    public function testFittingIsDescribedAndItsEftTextJoinsTheLoadedChargeAndIgnoresTheCargoAsAnExigence(): void
    {
        $user = $this->userOf([$this->character('Aria Solberg', self::ARIA_EVE_ID, [self::FITTINGS_SCOPE])]);
        $fittingsService = $this->serviceAnswering([self::ARIA_EVE_ID => [
            new CharacterFitting(7_219_201, 'Rifter brawl', self::RIFTER, [
                new CharacterFittingItem(self::NANITE_REPAIR_PASTE, 'Cargo', 100),
                new CharacterFittingItem(self::EMP_S, 'HiSlot0', 1),
                new CharacterFittingItem(self::WARRIOR_I, 'DroneBay', 5),
                new CharacterFittingItem(self::AUTOCANNON, 'HiSlot0', 1),
                new CharacterFittingItem(self::DAMAGE_CONTROL, 'LoSlot0', 1),
            ]),
        ]]);
        $expectedTypeIds = [self::EMP_S, self::AUTOCANNON, self::DAMAGE_CONTROL, self::WARRIOR_I, self::RIFTER, self::NANITE_REPAIR_PASTE];
        sort($expectedTypeIds);
        $typeRepository = $this->typeRepositoryExpectingOneCallFor($expectedTypeIds);

        $reports = (new CharacterFittingsReader($fittingsService, $typeRepository))->of($user);

        self::assertSame(
            [[7_219_201, 'Rifter brawl', self::RIFTER, 'Rifter', 5, "[Rifter, Rifter brawl]\nDamage Control II\n\n200mm AutoCannon I, EMP S\n\nWarrior I x5\n\nNanite Repair Paste x100"]],
            $this->fittingsOf($reports, static fn (array $fitting): array => [$fitting['fittingId'], $fitting['name'], $fitting['hullTypeId'], $fitting['hullName'], $fitting['itemCount'], $fitting['eft']]),
        );
    }

    public function testTypeAbsentFromTheSdeIsWrittenAsTypeNumberAndAHullAbsentFromTheSdeHasTheSameFallbackName(): void
    {
        $user = $this->userOf([$this->character('Aria Solberg', self::ARIA_EVE_ID, [self::FITTINGS_SCOPE])]);
        $fittingsService = $this->serviceAnswering([self::ARIA_EVE_ID => [
            new CharacterFitting(7_219_301, 'Retired hull', self::HULL_ABSENT_FROM_SDE, [
                new CharacterFittingItem(self::TYPE_ABSENT_FROM_SDE, 'MedSlot0', 1),
            ]),
        ]]);

        $reports = (new CharacterFittingsReader($fittingsService, $this->typeRepository()))->of($user);

        self::assertSame(
            [[self::HULL_ABSENT_FROM_SDE, 'Type #999998', "[Type #999998, Retired hull]\nType #999999"]],
            $this->fittingsOf($reports, static fn (array $fitting): array => [$fitting['hullTypeId'], $fitting['hullName'], $fitting['eft']]),
        );
    }

    public function testCharactersAreSortedByNameAndFittingsByName(): void
    {
        $user = $this->userOf([
            $this->character('Cleo Vance', self::CLEO_EVE_ID, [self::FITTINGS_SCOPE]),
            $this->character('Aria Solberg', self::ARIA_EVE_ID, [self::FITTINGS_SCOPE]),
            $this->character('Brann Holt', self::BRANN_EVE_ID, [self::FITTINGS_SCOPE]),
        ]);
        $fittingsService = $this->serviceAnswering([
            self::ARIA_EVE_ID => [
                new CharacterFitting(7_219_402, 'Charlie fit', self::MERLIN, []),
                new CharacterFitting(7_219_403, 'Alpha fit', self::RIFTER, []),
                new CharacterFitting(7_219_401, 'Bravo fit', self::MERLIN, []),
            ],
            self::BRANN_EVE_ID => [],
            self::CLEO_EVE_ID => [],
        ]);

        $reports = (new CharacterFittingsReader($fittingsService, $this->typeRepository()))->of($user);

        self::assertSame(
            ['Aria Solberg', 'Brann Holt', 'Cleo Vance'],
            array_map(static fn (CharacterFittingsReport $report): string => $report->characterName, $reports),
        );
        self::assertSame(
            [[7_219_403, 'Alpha fit'], [7_219_401, 'Bravo fit'], [7_219_402, 'Charlie fit']],
            $this->fittingsOf([$reports[0]], static fn (array $fitting): array => [$fitting['fittingId'], $fitting['name']]),
        );
    }

    /**
     * @param list<CharacterFittingsReport> $reports
     *
     * @return list<array{int, string, string, list<int>}>
     */
    private function summaryOf(array $reports): array
    {
        return array_map(
            static fn (CharacterFittingsReport $report): array => [$report->characterId, $report->characterName, $report->status, array_column($report->fittings, 'fittingId')],
            $reports,
        );
    }

    /**
     * @param list<CharacterFittingsReport>               $reports
     * @param callable(array<string, mixed>): list<mixed> $project
     *
     * @return list<list<mixed>>
     */
    private function fittingsOf(array $reports, callable $project): array
    {
        $rows = [];
        foreach ($reports as $report) {
            foreach ($report->fittings as $fitting) {
                $rows[] = $project($fitting);
            }
        }

        return $rows;
    }

    /**
     * @param array<int, list<CharacterFitting>|\Throwable> $answersByEveCharacterId
     */
    private function serviceAnswering(array $answersByEveCharacterId): CharacterFittingsService
    {
        $fittingsService = $this->createStub(CharacterFittingsService::class);
        $fittingsService->method('getFittings')->willReturnCallback(
            static function (Character $character) use ($answersByEveCharacterId): array {
                $answer = $answersByEveCharacterId[$character->getEveCharacterId()];
                if ($answer instanceof \Throwable) {
                    throw $answer;
                }

                return $answer;
            },
        );

        return $fittingsService;
    }

    private function typeRepository(): InvTypeRepository
    {
        $repository = $this->createStub(InvTypeRepository::class);
        $repository->method('findByTypeIds')->willReturnCallback($this->sdeTypesAmong(...));

        return $repository;
    }

    /**
     * @param list<int> $expectedTypeIds
     */
    private function typeRepositoryExpectingOneCallFor(array $expectedTypeIds): InvTypeRepository
    {
        $repository = $this->createMock(InvTypeRepository::class);
        $repository->expects(self::once())
            ->method('findByTypeIds')
            ->with(self::callback(static function (array $typeIds) use ($expectedTypeIds): bool {
                $distinct = array_values(array_unique($typeIds));
                sort($distinct);

                return $distinct === $expectedTypeIds;
            }))
            ->willReturnCallback($this->sdeTypesAmong(...));

        return $repository;
    }

    /**
     * @param list<int> $typeIds
     *
     * @return array<int, InvType>
     */
    private function sdeTypesAmong(array $typeIds): array
    {
        $ship = $this->groupOf(25, 'Frigate', 6, 'Ship');
        $module = $this->groupOf(60, 'Damage Control', 7, 'Module');
        $charge = $this->groupOf(83, 'Projectile Ammo', 8, 'Charge');
        $drone = $this->groupOf(100, 'Combat Drone', 18, 'Drone');
        $types = [];
        foreach ([
            [self::RIFTER, 'Rifter', $ship],
            [self::MERLIN, 'Merlin', $ship],
            [self::DAMAGE_CONTROL, 'Damage Control II', $module],
            [self::AUTOCANNON, '200mm AutoCannon I', $module],
            [self::EMP_S, 'EMP S', $charge],
            [self::NANITE_REPAIR_PASTE, 'Nanite Repair Paste', $charge],
            [self::WARRIOR_I, 'Warrior I', $drone],
        ] as [$typeId, $typeName, $group]) {
            $types[$typeId] = (new InvType())->setTypeId($typeId)->setTypeName($typeName)->setGroup($group)->setPublished(true);
        }

        return array_intersect_key($types, array_flip($typeIds));
    }

    private function groupOf(int $groupId, string $groupName, int $categoryId, string $categoryName): InvGroup
    {
        $category = (new InvCategory())->setCategoryId($categoryId)->setCategoryName($categoryName);

        return (new InvGroup())->setGroupId($groupId)->setGroupName($groupName)->setCategory($category);
    }

    /**
     * @param list<string>|null $scopes
     */
    private function character(string $name, int $eveCharacterId, ?array $scopes, bool $authValid = true): Character
    {
        $character = (new Character())->setEveCharacterId($eveCharacterId)->setName($name);
        if (null !== $scopes) {
            $character->setEveToken((new EveToken())->setScopes($scopes));
        }
        if (!$authValid) {
            $character->markAuthInvalid();
        }

        return $character;
    }

    /**
     * @param list<Character> $characters
     */
    private function userOf(array $characters): User
    {
        $user = new User();
        foreach ($characters as $character) {
            $user->addCharacter($character);
        }

        return $user;
    }
}
