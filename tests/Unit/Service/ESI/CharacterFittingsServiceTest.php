<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Dto\CharacterFitting;
use App\Dto\CharacterFittingItem;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Service\ESI\CharacterFittingsService;
use App\Service\ESI\EsiClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CharacterFittingsService::class)]
#[CoversClass(CharacterFitting::class)]
#[CoversClass(CharacterFittingItem::class)]
#[Group('issue-2219')]
final class CharacterFittingsServiceTest extends TestCase
{
    private const int EVE_CHARACTER_ID = 2_219_000_021;
    private const string FITTINGS_SCOPE = 'esi-fittings.read_fittings.v1';

    private const array FITTING_ROW = [
        'fitting_id' => 7_219_001,
        'name' => 'Rifter brawl',
        'description' => 'Close range',
        'ship_type_id' => 587,
        'items' => [
            ['type_id' => 2_048, 'flag' => 'LoSlot0', 'quantity' => 1],
            ['type_id' => 484, 'flag' => 'HiSlot0', 'quantity' => 1],
            ['type_id' => 185, 'flag' => 'HiSlot0', 'quantity' => 1],
            ['type_id' => 2_486, 'flag' => 'DroneBay', 'quantity' => 5],
        ],
    ];

    public function testFittingsAreReadFromTheCharacterFittingsEndpointWithItsTokenAndMappedToDtos(): void
    {
        $character = $this->character();
        $secondRow = ['fitting_id' => 7_219_002, 'name' => 'Empty hull', 'description' => '', 'ship_type_id' => 603, 'items' => []];
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::once())
            ->method('getWithCache')
            ->with('/characters/'.self::EVE_CHARACTER_ID.'/fittings/', $character->getEveToken())
            ->willReturn([self::FITTING_ROW, $secondRow]);

        $fittings = (new CharacterFittingsService($esiClient))->getFittings($character);

        self::assertEquals(
            [
                new CharacterFitting(7_219_001, 'Rifter brawl', 587, [
                    new CharacterFittingItem(2_048, 'LoSlot0', 1),
                    new CharacterFittingItem(484, 'HiSlot0', 1),
                    new CharacterFittingItem(185, 'HiSlot0', 1),
                    new CharacterFittingItem(2_486, 'DroneBay', 5),
                ]),
                new CharacterFitting(7_219_002, 'Empty hull', 603, []),
            ],
            $fittings,
        );
    }

    public function testCharacterWithoutAnySavedFittingGetsAnEmptyList(): void
    {
        self::assertSame([], (new CharacterFittingsService($this->clientReturning([])))->getFittings($this->character()));
    }

    public function testCharacterWithoutTokenRequiresAuthenticationAndNoEsiCallIsMade(): void
    {
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::never())->method('getWithCache');
        $character = (new Character())->setEveCharacterId(self::EVE_CHARACTER_ID)->setName('Aria Solberg');

        $this->expectException(EveAuthRequiredException::class);

        (new CharacterFittingsService($esiClient))->getFittings($character);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refusedFittingRows(): iterable
    {
        foreach (['fitting_id', 'ship_type_id'] as $field) {
            yield $field.' absent' => [self::withoutKey(self::FITTING_ROW, $field)];
            yield $field.' as a string' => [[...self::FITTING_ROW, $field => '587']];
            yield $field.' as a float' => [[...self::FITTING_ROW, $field => 587.5]];
            yield $field.' as null' => [[...self::FITTING_ROW, $field => null]];
        }
        yield 'name absent' => [self::withoutKey(self::FITTING_ROW, 'name')];
        yield 'name as an integer' => [[...self::FITTING_ROW, 'name' => 5]];
        yield 'name as null' => [[...self::FITTING_ROW, 'name' => null]];
        yield 'items absent' => [self::withoutKey(self::FITTING_ROW, 'items')];
        yield 'items as a string' => [[...self::FITTING_ROW, 'items' => 'HiSlot0']];
        yield 'items as null' => [[...self::FITTING_ROW, 'items' => null]];
        yield 'item that is not an object' => [[...self::FITTING_ROW, 'items' => ['HiSlot0']]];
    }

    /**
     * @param array<string, mixed> $row
     */
    #[DataProvider('refusedFittingRows')]
    public function testFittingRowIncompleteOrOfTheWrongTypeIsRefusedWithABadGatewayEsiError(array $row): void
    {
        $this->assertRefused([$row]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refusedItems(): iterable
    {
        $item = ['type_id' => 484, 'flag' => 'HiSlot0', 'quantity' => 1];
        foreach (['type_id', 'quantity'] as $field) {
            yield $field.' absent' => [self::withoutKey($item, $field)];
            yield $field.' as a string' => [[...$item, $field => '1']];
            yield $field.' as a float' => [[...$item, $field => 1.5]];
            yield $field.' as null' => [[...$item, $field => null]];
        }
        yield 'flag absent' => [self::withoutKey($item, 'flag')];
        yield 'flag as an integer' => [[...$item, 'flag' => 5]];
        yield 'flag as null' => [[...$item, 'flag' => null]];
        yield 'flag outside the enumeration' => [[...$item, 'flag' => 'Wardrobe']];
    }

    /**
     * @param array<string, mixed> $item
     */
    #[DataProvider('refusedItems')]
    public function testItemIncompleteOrOfTheWrongTypeIsRefusedWithABadGatewayEsiError(array $item): void
    {
        $this->assertRefused([[...self::FITTING_ROW, 'items' => [self::FITTING_ROW['items'][0], $item]]]);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function itemFlags(): iterable
    {
        foreach (['RigSlot2', 'ServiceSlot7', 'SubSystemSlot3', 'MedSlot0', 'LoSlot7', 'FighterBay', 'Invalid', 'Cargo'] as $flag) {
            yield 'accepts '.$flag => [$flag, true];
        }
        foreach (['HiSlot8', 'xHiSlot0', 'HiSlot00', 'hiSlot0', 'HiSlot', 'Wardrobe'] as $flag) {
            yield 'refuses '.$flag => [$flag, false];
        }
    }

    #[DataProvider('itemFlags')]
    public function testOnlyTheFlagsOfTheEsiEnumerationAreAccepted(string $flag, bool $accepted): void
    {
        $row = ['fitting_id' => 1, 'name' => 'Fit', 'description' => '', 'ship_type_id' => 587, 'items' => [['type_id' => 1, 'flag' => $flag, 'quantity' => 1]]];

        if ($accepted) {
            self::assertSame($flag, (new CharacterFittingsService($this->clientReturning([$row])))->getFittings($this->character())[0]->items[0]->flag);

            return;
        }
        $this->assertRefused([$row]);
    }

    public function testRowThatIsNotAnObjectIsRefusedWithABadGatewayEsiError(): void
    {
        $this->assertRefused(['not a fitting']);
    }

    /**
     * @param list<mixed> $rows
     */
    private function assertRefused(array $rows): void
    {
        try {
            (new CharacterFittingsService($this->clientReturning($rows)))->getFittings($this->character());
        } catch (EsiApiException $exception) {
            self::assertSame(502, $exception->statusCode);

            return;
        }

        self::fail('The incomplete ESI fitting was accepted');
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function withoutKey(array $row, string $key): array
    {
        unset($row[$key]);

        return $row;
    }

    /**
     * @param list<mixed> $rows
     */
    private function clientReturning(array $rows): EsiClient
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getWithCache')->willReturn($rows);

        return $esiClient;
    }

    private function character(): Character
    {
        $character = (new Character())->setEveCharacterId(self::EVE_CHARACTER_ID)->setName('Aria Solberg');
        $character->setEveToken((new EveToken())->setScopes([self::FITTINGS_SCOPE]));

        return $character;
    }
}
