<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Doctrine;

use App\Dto\CharacterKillmail;
use App\Dto\CharacterLossReading;
use App\Dto\RecentCharacterKillmails;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Enum\LossReadingStatus;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Service\ESI\AuthenticationService;
use App\Service\ESI\CharacterKillmailsService;
use App\Service\Industry\Doctrine\CharacterLossReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CharacterLossReader::class)]
#[CoversClass(CharacterLossReading::class)]
#[Group('issue-2221')]
final class CharacterLossReaderTest extends TestCase
{
    private const int EVE_CHARACTER_ID = 2_221_000_001;
    private const int OTHER_EVE_CHARACTER_ID = 2_221_000_002;
    private const int RIFTER = 587;
    private const int SABRE = 22456;
    private const string SINCE = '2026-12-26T12:00:00Z';

    public function testTheKillmailsScopeIsOneOfTheRequestedScopes(): void
    {
        self::assertContains(CharacterLossReader::KILLMAILS_SCOPE, AuthenticationService::REQUIRED_SCOPES);
    }

    public function testOnlyTheLossesOfTheCharacterInsideThePeriodAreKept(): void
    {
        $reading = $this->readerOf($this->recent([
            $this->killmail(905, '2027-01-01T09:00:00Z', self::EVE_CHARACTER_ID, self::RIFTER),
            $this->killmail(904, '2027-01-01T08:00:00Z', self::OTHER_EVE_CHARACTER_ID, self::SABRE),
            $this->killmail(903, '2026-12-31T08:00:00Z', self::EVE_CHARACTER_ID, self::RIFTER),
            $this->killmail(902, '2026-12-25T08:00:00Z', self::EVE_CHARACTER_ID, self::SABRE),
            $this->killmail(901, '2026-12-20T08:00:00Z', null, self::SABRE),
        ]))->read($this->character(), new \DateTimeImmutable(self::SINCE));

        self::assertSame(LossReadingStatus::Read, $reading->status);
        self::assertSame([self::RIFTER, self::RIFTER], $reading->lostShipTypeIds);
        self::assertSame(self::EVE_CHARACTER_ID, $reading->eveCharacterId);
        self::assertSame('Aria Solberg', $reading->characterName);
    }

    public function testACharacterWithoutKillmailsScopeIsNotReadAndIsReportedMissingScope(): void
    {
        $killmails = $this->createMock(CharacterKillmailsService::class);
        $killmails->expects(self::never())->method('getRecent');
        $character = (new Character())->setEveCharacterId(self::EVE_CHARACTER_ID)->setName('Aria Solberg');
        $character->setEveToken((new EveToken())->setScopes(['esi-skills.read_skills.v1']));

        $reading = (new CharacterLossReader($killmails))->read($character, new \DateTimeImmutable(self::SINCE));

        self::assertSame(LossReadingStatus::MissingScope, $reading->status);
        self::assertSame([], $reading->lostShipTypeIds);
    }

    public function testACharacterWithoutTokenIsReportedMissingScope(): void
    {
        $killmails = $this->createMock(CharacterKillmailsService::class);
        $killmails->expects(self::never())->method('getRecent');

        $reading = (new CharacterLossReader($killmails))->read(
            (new Character())->setEveCharacterId(self::EVE_CHARACTER_ID)->setName('Aria Solberg'),
            new \DateTimeImmutable(self::SINCE),
        );

        self::assertSame(LossReadingStatus::MissingScope, $reading->status);
    }

    public function testFiftyKillmailsReadWithTheOldestStillInThePeriodMakeTheReadingPartialButKeepItsLosses(): void
    {
        $reading = $this->readerOf($this->recent([
            $this->killmail(905, '2027-01-01T09:00:00Z', self::EVE_CHARACTER_ID, self::RIFTER),
            $this->killmail(904, '2026-12-30T08:00:00Z', self::OTHER_EVE_CHARACTER_ID, self::SABRE),
        ], true))->read($this->character(), new \DateTimeImmutable(self::SINCE));

        self::assertSame(LossReadingStatus::Partial, $reading->status);
        self::assertSame([self::RIFTER], $reading->lostShipTypeIds);
    }

    public function testOlderKillmailsBeyondThePeriodDoNotMakeTheReadingPartial(): void
    {
        $reading = $this->readerOf($this->recent([
            $this->killmail(905, '2027-01-01T09:00:00Z', self::EVE_CHARACTER_ID, self::RIFTER),
            $this->killmail(904, '2026-12-20T08:00:00Z', self::OTHER_EVE_CHARACTER_ID, self::SABRE),
        ], true))->read($this->character(), new \DateTimeImmutable(self::SINCE));

        self::assertSame(LossReadingStatus::Read, $reading->status);
    }

    public function testAnEsiFailureIsReportedUnavailableNotAsNoLoss(): void
    {
        $killmails = $this->createStub(CharacterKillmailsService::class);
        $killmails->method('getRecent')->willThrowException(EsiApiException::fromResponse(502, 'incomplete', '/x'));

        $reading = (new CharacterLossReader($killmails))->read($this->character(), new \DateTimeImmutable(self::SINCE));

        self::assertSame(LossReadingStatus::Unavailable, $reading->status);
        self::assertSame([], $reading->lostShipTypeIds);
    }

    public function testATokenThatCannotBeRefreshedIsReportedUnavailable(): void
    {
        $killmails = $this->createStub(CharacterKillmailsService::class);
        $killmails->method('getRecent')->willThrowException(new EveAuthRequiredException((string) self::EVE_CHARACTER_ID));

        $reading = (new CharacterLossReader($killmails))->read($this->character(), new \DateTimeImmutable(self::SINCE));

        self::assertSame(LossReadingStatus::Unavailable, $reading->status);
    }

    private function readerOf(RecentCharacterKillmails $recent): CharacterLossReader
    {
        $killmails = $this->createStub(CharacterKillmailsService::class);
        $killmails->method('getRecent')->willReturn($recent);

        return new CharacterLossReader($killmails);
    }

    /**
     * @param list<CharacterKillmail> $killmails
     */
    private function recent(array $killmails, bool $olderKillmailsMayExist = false): RecentCharacterKillmails
    {
        return new RecentCharacterKillmails($killmails, $olderKillmailsMayExist);
    }

    private function killmail(int $killmailId, string $time, ?int $victimCharacterId, int $shipTypeId): CharacterKillmail
    {
        return new CharacterKillmail($killmailId, new \DateTimeImmutable($time), $victimCharacterId, $shipTypeId);
    }

    private function character(): Character
    {
        $character = (new Character())->setEveCharacterId(self::EVE_CHARACTER_ID)->setName('Aria Solberg');
        $character->setEveToken((new EveToken())->setScopes([CharacterLossReader::KILLMAILS_SCOPE]));

        return $character;
    }
}
