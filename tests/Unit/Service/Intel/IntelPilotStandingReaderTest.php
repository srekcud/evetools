<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Service\ESI\EsiClient;
use App\Service\Intel\IntelPilotStandingReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(IntelPilotStandingReader::class)]
#[Group('issue-1671')]
final class IntelPilotStandingReaderTest extends TestCase
{
    private const string CORPORATION_SCOPE = 'esi-corporations.read_contacts.v1';
    private const string ALLIANCE_SCOPE = 'esi-alliances.read_contacts.v1';

    private const int MAIN_CORPORATION_ID = 98_171_001;
    private const int MAIN_ALLIANCE_ID = 99_171_001;
    private const string CORPORATION_CONTACTS = '/corporations/98171001/contacts/';
    private const string ALLIANCE_CONTACTS = '/alliances/99171001/contacts/';

    private const int PILOT_WITH_OWN_CONTACT = 2_112_171_101;
    private const int PILOT_WITH_CORPORATION_CONTACT = 2_112_171_102;
    private const int PILOT_WITH_ALLIANCE_CONTACT = 2_112_171_103;
    private const int PILOT_WITHOUT_CONTACT = 2_112_171_104;
    private const int PILOT_WITHOUT_ALLIANCE = 2_112_171_105;

    private const int OWN_CONTACT_CORPORATION_ID = 98_171_101;
    private const int CORPORATION_CONTACT_CORPORATION_ID = 98_171_102;
    private const int ALLIANCE_CONTACT_CORPORATION_ID = 98_171_103;
    private const int FREE_CORPORATION_ID = 98_171_104;
    private const int OWN_CONTACT_ALLIANCE_ID = 99_171_101;
    private const int CORPORATION_CONTACT_ALLIANCE_ID = 99_171_102;
    private const int ALLIANCE_CONTACT_ALLIANCE_ID = 99_171_103;
    private const int FREE_ALLIANCE_ID = 99_171_104;

    public function testMostSpecificContactWinsPilotThenCorporationThenAlliance(): void
    {
        $token = $this->token([self::CORPORATION_SCOPE, self::ALLIANCE_SCOPE]);
        $tokensUsed = [];
        $reader = $this->readerAnswering([
            self::CORPORATION_CONTACTS => [
                $this->contact(self::OWN_CONTACT_CORPORATION_ID, 'corporation', -10.0),
                $this->contact(self::CORPORATION_CONTACT_CORPORATION_ID, 'corporation', -5.0),
                $this->contact(self::PILOT_WITH_OWN_CONTACT, 'character', 7.5),
            ],
            self::ALLIANCE_CONTACTS => [
                $this->contact(self::OWN_CONTACT_ALLIANCE_ID, 'alliance', -5.0),
                $this->contact(self::CORPORATION_CONTACT_ALLIANCE_ID, 'alliance', 10.0),
                $this->contact(self::ALLIANCE_CONTACT_ALLIANCE_ID, 'alliance', 5.0),
            ],
        ], tokensUsed: $tokensUsed);

        $standings = $reader->standingsFor($this->userWith($token), $this->pilots());

        $this->assertSame([
            self::PILOT_WITH_OWN_CONTACT => ['state' => 'blue', 'value' => 7.5, 'source' => 'character', 'reason' => null],
            self::PILOT_WITH_CORPORATION_CONTACT => ['state' => 'red', 'value' => -5.0, 'source' => 'corporation', 'reason' => null],
            self::PILOT_WITH_ALLIANCE_CONTACT => ['state' => 'blue', 'value' => 5.0, 'source' => 'alliance', 'reason' => null],
            self::PILOT_WITHOUT_CONTACT => ['state' => 'neutral', 'value' => null, 'source' => null, 'reason' => null],
            self::PILOT_WITHOUT_ALLIANCE => ['state' => 'neutral', 'value' => null, 'source' => null, 'reason' => null],
        ], $standings);
        $this->assertSame([$token, $token], $tokensUsed);
    }

    public function testSameSpecificityInBothListsKeepsTheLowestValue(): void
    {
        $reader = $this->readerAnswering([
            self::CORPORATION_CONTACTS => [
                $this->contact(self::PILOT_WITH_OWN_CONTACT, 'character', 5.0),
                $this->contact(self::CORPORATION_CONTACT_CORPORATION_ID, 'corporation', 10.0),
            ],
            self::ALLIANCE_CONTACTS => [
                $this->contact(self::PILOT_WITH_OWN_CONTACT, 'character', -5.0),
                $this->contact(self::CORPORATION_CONTACT_CORPORATION_ID, 'corporation', 0.0),
            ],
        ]);

        $standings = $reader->standingsFor($this->userWith($this->token([self::CORPORATION_SCOPE, self::ALLIANCE_SCOPE])), $this->pilots());

        $this->assertSame(['state' => 'red', 'value' => -5.0, 'source' => 'character', 'reason' => null], $standings[self::PILOT_WITH_OWN_CONTACT]);
        $this->assertSame(['state' => 'neutral', 'value' => 0.0, 'source' => 'corporation', 'reason' => null], $standings[self::PILOT_WITH_CORPORATION_CONTACT]);
    }

    public function testUserWithoutAllianceReadsOnlyTheCorporationListAndNeedsOnlyItsScope(): void
    {
        $endpointsRead = [];
        $reader = $this->readerAnswering([
            self::CORPORATION_CONTACTS => [$this->contact(self::ALLIANCE_CONTACT_CORPORATION_ID, 'corporation', -7.5)],
        ], endpointsRead: $endpointsRead);

        $standings = $reader->standingsFor($this->userWith($this->token([self::CORPORATION_SCOPE]), allianceId: null), $this->pilots());

        $this->assertSame([self::CORPORATION_CONTACTS], $endpointsRead);
        $this->assertSame(['state' => 'red', 'value' => -7.5, 'source' => 'corporation', 'reason' => null], $standings[self::PILOT_WITH_ALLIANCE_CONTACT]);
        $this->assertSame(['state' => 'neutral', 'value' => null, 'source' => null, 'reason' => null], $standings[self::PILOT_WITHOUT_CONTACT]);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function incompleteScopes(): iterable
    {
        yield 'corporation scope missing' => [[self::ALLIANCE_SCOPE]];
        yield 'alliance scope missing' => [[self::CORPORATION_SCOPE]];
        yield 'no scope at all' => [[]];
    }

    /**
     * @param list<string> $scopes
     */
    #[DataProvider('incompleteScopes')]
    public function testMissingScopeGivesUnknownScopeMissingWithoutAnyEsiCall(array $scopes): void
    {
        $endpointsRead = [];
        $reader = $this->readerAnswering([], endpointsRead: $endpointsRead);

        $standings = $reader->standingsFor($this->userWith($this->token($scopes)), $this->pilots());

        $this->assertCount(5, $standings);
        foreach ($standings as $standing) {
            $this->assertSame(['state' => 'unknown', 'value' => null, 'source' => null, 'reason' => 'scope_missing'], $standing);
        }
        $this->assertSame([], $endpointsRead);
    }

    public function testMissingMainCharacterGivesUnknownNoMainCharacter(): void
    {
        $reader = $this->readerAnswering([]);

        $standings = $reader->standingsFor(new User(), $this->pilots());

        $this->assertSame(['state' => 'unknown', 'value' => null, 'source' => null, 'reason' => 'no_main_character'], $standings[self::PILOT_WITHOUT_CONTACT]);
        $this->assertCount(5, $standings);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function failedContactReads(): iterable
    {
        yield '403' => [403, 'forbidden'];
        yield '500' => [500, 'unavailable'];
        yield '404' => [404, 'unavailable'];
    }

    #[DataProvider('failedContactReads')]
    public function testEsiFailureOnAListGivesUnknownWithTheMatchingReason(int $statusCode, string $expectedReason): void
    {
        $reader = $this->readerAnswering([
            self::CORPORATION_CONTACTS => [],
            self::ALLIANCE_CONTACTS => EsiApiException::fromResponse($statusCode, 'ESI failure', self::ALLIANCE_CONTACTS),
        ]);

        $standings = $reader->standingsFor($this->userWith($this->token([self::CORPORATION_SCOPE, self::ALLIANCE_SCOPE])), $this->pilots());

        $this->assertSame(['state' => 'unknown', 'value' => null, 'source' => null, 'reason' => $expectedReason], $standings[self::PILOT_WITHOUT_CONTACT]);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function propagatedStatusCodes(): iterable
    {
        yield 'error budget exhausted' => [420];
        yield 'rate limited' => [429];
    }

    #[DataProvider('propagatedStatusCodes')]
    public function testErrorBudgetAndRateLimitPropagateInsteadOfBecomingUnknown(int $statusCode): void
    {
        $reader = $this->readerAnswering([
            self::CORPORATION_CONTACTS => EsiApiException::fromResponse($statusCode, 'ESI limit', self::CORPORATION_CONTACTS),
        ]);

        try {
            $reader->standingsFor($this->userWith($this->token([self::CORPORATION_SCOPE, self::ALLIANCE_SCOPE])), $this->pilots());
            $this->fail('The ESI limit must propagate');
        } catch (EsiApiException $exception) {
            $this->assertSame($statusCode, $exception->statusCode);
        }
    }

    public function testContactTargetingThePilotWithoutStandingGivesUnknownNoStanding(): void
    {
        $reader = $this->readerAnswering([
            self::CORPORATION_CONTACTS => [['contact_id' => self::PILOT_WITH_OWN_CONTACT, 'contact_type' => 'character', 'label_ids' => []]],
            self::ALLIANCE_CONTACTS => [],
        ]);

        $standings = $reader->standingsFor($this->userWith($this->token([self::CORPORATION_SCOPE, self::ALLIANCE_SCOPE])), $this->pilots());

        $this->assertSame(['state' => 'unknown', 'value' => null, 'source' => null, 'reason' => 'no_standing'], $standings[self::PILOT_WITH_OWN_CONTACT]);
        $this->assertSame(['state' => 'neutral', 'value' => null, 'source' => null, 'reason' => null], $standings[self::PILOT_WITHOUT_CONTACT]);
    }

    /**
     * @return iterable<string, array<string, mixed>>
     */
    public static function malformedContacts(): iterable
    {
        $valid = ['contact_id' => self::PILOT_WITH_OWN_CONTACT, 'contact_type' => 'character', 'standing' => 5.0];
        yield 'contact_id absent' => [array_diff_key($valid, ['contact_id' => 0])];
        yield 'contact_id as string' => [[...$valid, 'contact_id' => '2112171101']];
        yield 'contact_id as null' => [[...$valid, 'contact_id' => null]];
        yield 'contact_type absent' => [array_diff_key($valid, ['contact_type' => 0])];
        yield 'contact_type as integer' => [[...$valid, 'contact_type' => 3]];
        yield 'standing as string' => [[...$valid, 'standing' => '5.0']];
        yield 'standing as null' => [[...$valid, 'standing' => null]];
    }

    /**
     * @param array<string, mixed> $contact
     */
    #[DataProvider('malformedContacts')]
    public function testMalformedContactEntryRaisesAnExplicitError(array $contact): void
    {
        $reader = $this->readerAnswering([self::CORPORATION_CONTACTS => [$contact], self::ALLIANCE_CONTACTS => []]);

        $this->expectException(\UnexpectedValueException::class);

        $reader->standingsFor($this->userWith($this->token([self::CORPORATION_SCOPE, self::ALLIANCE_SCOPE])), $this->pilots());
    }

    public function testContactListsAreCachedPerOwnerButNeverServedToACallerWithoutTheScope(): void
    {
        $esiCalls = 0;
        $cache = new ArrayAdapter();
        $answers = [
            self::CORPORATION_CONTACTS => [$this->contact(self::PILOT_WITH_OWN_CONTACT, 'character', -5.0)],
            self::ALLIANCE_CONTACTS => [],
        ];
        $reader = $this->readerAnswering($answers, calls: $esiCalls, cache: $cache);
        $withScopes = $this->userWith($this->token([self::CORPORATION_SCOPE, self::ALLIANCE_SCOPE]));

        $first = $reader->standingsFor($withScopes, $this->pilots());
        $second = $reader->standingsFor($withScopes, $this->pilots());
        $withoutScopes = $reader->standingsFor($this->userWith($this->token([])), $this->pilots());

        $this->assertSame(2, $esiCalls);
        $this->assertSame($first, $second);
        $this->assertSame('red', $second[self::PILOT_WITH_OWN_CONTACT]['state']);
        $this->assertSame('scope_missing', $withoutScopes[self::PILOT_WITH_OWN_CONTACT]['reason']);
        $this->assertSame('unknown', $withoutScopes[self::PILOT_WITH_OWN_CONTACT]['state']);
    }

    /**
     * @return list<array{characterId: int, corporationId: int, allianceId: ?int}>
     */
    private function pilots(): array
    {
        return [
            ['characterId' => self::PILOT_WITH_OWN_CONTACT, 'corporationId' => self::OWN_CONTACT_CORPORATION_ID, 'allianceId' => self::OWN_CONTACT_ALLIANCE_ID],
            ['characterId' => self::PILOT_WITH_CORPORATION_CONTACT, 'corporationId' => self::CORPORATION_CONTACT_CORPORATION_ID, 'allianceId' => self::CORPORATION_CONTACT_ALLIANCE_ID],
            ['characterId' => self::PILOT_WITH_ALLIANCE_CONTACT, 'corporationId' => self::ALLIANCE_CONTACT_CORPORATION_ID, 'allianceId' => self::ALLIANCE_CONTACT_ALLIANCE_ID],
            ['characterId' => self::PILOT_WITHOUT_CONTACT, 'corporationId' => self::FREE_CORPORATION_ID, 'allianceId' => self::FREE_ALLIANCE_ID],
            ['characterId' => self::PILOT_WITHOUT_ALLIANCE, 'corporationId' => self::FREE_CORPORATION_ID, 'allianceId' => null],
        ];
    }

    /**
     * @return array{contact_id: int, contact_type: string, standing: float}
     */
    private function contact(int $contactId, string $contactType, float $standing): array
    {
        return ['contact_id' => $contactId, 'contact_type' => $contactType, 'standing' => $standing];
    }

    /**
     * @param list<string> $scopes
     */
    private function token(array $scopes): EveToken
    {
        return (new EveToken())
            ->setAccessToken('access-token')
            ->setRefreshTokenEncrypted('refresh-token')
            ->setAccessTokenExpiresAt(new \DateTimeImmutable('+1 hour'))
            ->setScopes($scopes);
    }

    private function userWith(EveToken $token, ?int $allianceId = self::MAIN_ALLIANCE_ID): User
    {
        $character = (new Character())
            ->setEveCharacterId(2_112_171_100)
            ->setName('Ilsa Verhoeven')
            ->setCorporationId(self::MAIN_CORPORATION_ID)
            ->setCorporationName('Verhoeven Deep Core')
            ->setAllianceId($allianceId);
        $character->setEveToken($token);
        $user = new User();
        $user->addCharacter($character);
        $user->setMainCharacter($character);

        return $user;
    }

    /**
     * @param array<string, list<array<string, mixed>>|\Throwable> $answers
     * @param list<string> $endpointsRead
     * @param list<EveToken> $tokensUsed
     */
    private function readerAnswering(array $answers, array &$endpointsRead = [], array &$tokensUsed = [], int &$calls = 0, ?ArrayAdapter $cache = null): IntelPilotStandingReader
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getPaginated')->willReturnCallback(
            static function (string $endpoint, ?EveToken $token = null) use ($answers, &$endpointsRead, &$tokensUsed, &$calls): array {
                ++$calls;
                $endpointsRead[] = $endpoint;
                if (null !== $token) {
                    $tokensUsed[] = $token;
                }
                $answer = $answers[$endpoint] ?? throw new \LogicException('Unexpected ESI endpoint '.$endpoint);
                if ($answer instanceof \Throwable) {
                    throw $answer;
                }

                return $answer;
            },
        );

        return new IntelPilotStandingReader($esiClient, $cache ?? new ArrayAdapter());
    }
}
