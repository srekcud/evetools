<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Dto\CharacterKillmail;
use App\Dto\RecentCharacterKillmails;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Service\ESI\CharacterKillmailsService;
use App\Service\ESI\Dto\EsiBatchRequest;
use App\Service\ESI\EsiClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CharacterKillmailsService::class)]
#[CoversClass(CharacterKillmail::class)]
#[CoversClass(RecentCharacterKillmails::class)]
#[Group('issue-2221')]
final class CharacterKillmailsServiceTest extends TestCase
{
    private const int EVE_CHARACTER_ID = 2_221_000_001;
    private const int RIFTER = 587;
    private const string LIST_ENDPOINT = '/characters/2221000001/killmails/recent/';

    public function testTheListIsReadWithTheCharacterTokenAndEachDetailWithoutToken(): void
    {
        $character = $this->character();
        $esiClient = $this->createMock(EsiClient::class);
        $calls = [];
        $esiClient->expects(self::exactly(2))->method('getWithCache')->willReturnCallback(
            function (string $endpoint, ?EveToken $token) use (&$calls, $character): array {
                $calls[] = [$endpoint, $token === $character->getEveToken()];

                return self::LIST_ENDPOINT === $endpoint ? [$this->reference(900)] : $this->killmail('2027-01-01T08:00:00Z', self::EVE_CHARACTER_ID, self::RIFTER);
            },
        );

        (new CharacterKillmailsService($esiClient))->getRecent($character);

        self::assertSame([[self::LIST_ENDPOINT, true], ['/killmails/900/hash900/', false]], $calls);
    }

    public function testKillmailsAreReadNewestFirstWithVictimAndShip(): void
    {
        $esiClient = $this->clientFor(
            [$this->reference(900), $this->reference(905)],
            [900 => $this->killmail('2027-01-01T08:00:00Z', self::EVE_CHARACTER_ID, self::RIFTER), 905 => $this->killmail('2027-01-01T09:30:00Z', 91_000_001, 22456)],
        );

        $recent = (new CharacterKillmailsService($esiClient))->getRecent($this->character());

        self::assertEquals(
            [
                new CharacterKillmail(905, new \DateTimeImmutable('2027-01-01T09:30:00Z'), 91_000_001, 22456),
                new CharacterKillmail(900, new \DateTimeImmutable('2027-01-01T08:00:00Z'), self::EVE_CHARACTER_ID, self::RIFTER),
            ],
            $recent->killmails,
        );
        self::assertFalse($recent->olderKillmailsMayExist);
    }

    public function testDetailsArePrefetchedWithoutTokenBeforeBeingRead(): void
    {
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->method('getWithCache')->willReturnCallback(
            fn (string $endpoint): array => self::LIST_ENDPOINT === $endpoint ? [$this->reference(900)] : $this->killmail('2027-01-01T08:00:00Z', self::EVE_CHARACTER_ID, self::RIFTER),
        );
        $esiClient->expects(self::once())->method('prefetch')->with(self::callback(
            static fn (array $requests): bool => 1 === \count($requests)
                && $requests[0] instanceof EsiBatchRequest
                && '/killmails/900/hash900/' === $requests[0]->endpoint
                && null === $requests[0]->token,
        ));

        (new CharacterKillmailsService($esiClient))->getRecent($this->character());
    }

    public function testOnlyTheFiftyNewestKillmailsAreReadAndOlderOnesAreFlagged(): void
    {
        $ids = range(1000, 1000 + CharacterKillmailsService::MAXIMUM_KILLMAILS);
        $esiClient = $this->clientFor(
            array_map($this->reference(...), $ids),
            array_fill_keys($ids, $this->killmail('2027-01-01T08:00:00Z', self::EVE_CHARACTER_ID, self::RIFTER)),
        );

        $recent = (new CharacterKillmailsService($esiClient))->getRecent($this->character());

        self::assertCount(CharacterKillmailsService::MAXIMUM_KILLMAILS, $recent->killmails);
        self::assertSame(1000 + CharacterKillmailsService::MAXIMUM_KILLMAILS, $recent->killmails[0]->killmailId);
        self::assertSame(1001, $recent->killmails[CharacterKillmailsService::MAXIMUM_KILLMAILS - 1]->killmailId);
        self::assertTrue($recent->olderKillmailsMayExist);
    }

    public function testAVictimWithoutCharacterIdIsKeptWithANullVictim(): void
    {
        $detail = $this->killmail('2027-01-01T08:00:00Z', null, self::RIFTER);
        unset($detail['victim']['character_id']);

        $recent = (new CharacterKillmailsService($this->clientFor([$this->reference(900)], [900 => $detail])))->getRecent($this->character());

        self::assertNull($recent->killmails[0]->victimCharacterId);
    }

    public function testAKillmailWithoutShipTypeIsAnErrorNotADefault(): void
    {
        $detail = $this->killmail('2027-01-01T08:00:00Z', self::EVE_CHARACTER_ID, self::RIFTER);
        unset($detail['victim']['ship_type_id']);

        $this->expectException(EsiApiException::class);
        $this->expectExceptionMessage('"ship_type_id"');

        (new CharacterKillmailsService($this->clientFor([$this->reference(900)], [900 => $detail])))->getRecent($this->character());
    }

    public function testAKillmailWithAnUnreadableTimeIsAnError(): void
    {
        $this->expectException(EsiApiException::class);
        $this->expectExceptionMessage('killmail_time');

        (new CharacterKillmailsService($this->clientFor([$this->reference(900)], [900 => $this->killmail('not a date', self::EVE_CHARACTER_ID, self::RIFTER)])))->getRecent($this->character());
    }

    public function testAListRowWithoutHashIsAnError(): void
    {
        $this->expectException(EsiApiException::class);
        $this->expectExceptionMessage('killmail_hash');

        (new CharacterKillmailsService($this->clientFor([['killmail_id' => 900]], [])))->getRecent($this->character());
    }

    public function testACharacterWithoutTokenRequiresAuthentication(): void
    {
        $this->expectException(EveAuthRequiredException::class);

        (new CharacterKillmailsService($this->createStub(EsiClient::class)))->getRecent((new Character())->setEveCharacterId(self::EVE_CHARACTER_ID));
    }

    /**
     * @param list<array<string, mixed>> $references
     * @param array<int, array<string, mixed>> $detailByKillmailId
     */
    private function clientFor(array $references, array $detailByKillmailId): EsiClient
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getWithCache')->willReturnCallback(
            static function (string $endpoint) use ($references, $detailByKillmailId): array {
                if (self::LIST_ENDPOINT === $endpoint) {
                    return $references;
                }
                preg_match('#^/killmails/(\d+)/#', $endpoint, $matches);

                return $detailByKillmailId[(int) $matches[1]];
            },
        );

        return $esiClient;
    }

    /**
     * @return array<string, mixed>
     */
    private function reference(int $killmailId): array
    {
        return ['killmail_id' => $killmailId, 'killmail_hash' => 'hash' . $killmailId];
    }

    /**
     * @return array<string, mixed>
     */
    private function killmail(string $time, ?int $victimCharacterId, int $shipTypeId): array
    {
        return [
            'killmail_time' => $time,
            'solar_system_id' => 30_000_142,
            'victim' => ['character_id' => $victimCharacterId, 'ship_type_id' => $shipTypeId, 'damage_taken' => 1200],
            'attackers' => [],
        ];
    }

    private function character(): Character
    {
        $character = (new Character())->setEveCharacterId(self::EVE_CHARACTER_ID)->setName('Aria Solberg');
        $character->setEveToken((new EveToken())->setScopes(['esi-killmails.read_killmails.v1']));

        return $character;
    }
}
