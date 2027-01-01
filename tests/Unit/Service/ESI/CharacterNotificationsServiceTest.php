<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Dto\CharacterNotification;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Service\ESI\CharacterNotificationsService;
use App\Service\ESI\EsiClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CharacterNotificationsService::class)]
#[CoversClass(CharacterNotification::class)]
#[Group('issue-2211')]
final class CharacterNotificationsServiceTest extends TestCase
{
    private const int EVE_CHARACTER_ID = 2_112_211_001;

    private const array ROW = [
        'is_read' => false,
        'notification_id' => 1_729_000_001,
        'sender_id' => 1_000_137,
        'sender_type' => 'corporation',
        'text' => "solarsystemID: 30000142\nstructureTypeID: 35832\n",
        'timestamp' => '2027-01-01T09:15:00Z',
        'type' => 'StructureUnderAttack',
    ];

    public function testNotificationsAreReadFromTheCharacterNotificationsEndpointWithItsToken(): void
    {
        $character = $this->character();
        $esiClient = $this->createMock(EsiClient::class);
        $esiClient->expects(self::once())
            ->method('getWithCache')
            ->with('/characters/' . self::EVE_CHARACTER_ID . '/notifications/', $character->getEveToken())
            ->willReturn([self::ROW]);

        $notifications = (new CharacterNotificationsService($esiClient))->getNotifications($character);

        self::assertEquals(
            [new CharacterNotification(1_729_000_001, 'StructureUnderAttack', "solarsystemID: 30000142\nstructureTypeID: 35832\n", '2027-01-01T09:15:00Z')],
            $notifications,
        );
    }

    public function testRowsKeepTheEsiOrderAndUnknownTypesAreKept(): void
    {
        $otherRow = [...self::ROW, 'notification_id' => 1_729_000_002, 'type' => 'CorpAllBillMsg', 'text' => 'amount: 100'];

        $notifications = (new CharacterNotificationsService($this->clientReturning([$otherRow, self::ROW])))->getNotifications($this->character());

        self::assertSame([1_729_000_002, 1_729_000_001], array_map(static fn (CharacterNotification $notification): int => $notification->notificationId, $notifications));
        self::assertSame(['CorpAllBillMsg', 'StructureUnderAttack'], array_map(static fn (CharacterNotification $notification): string => $notification->type, $notifications));
    }

    public function testCharacterWithoutTokenRequiresAuthentication(): void
    {
        $character = (new Character())->setEveCharacterId(self::EVE_CHARACTER_ID)->setName('Aria Solberg');

        $this->expectException(EveAuthRequiredException::class);

        (new CharacterNotificationsService($this->createStub(EsiClient::class)))->getNotifications($character);
    }

    /**
     * @return iterable<string, array{string, mixed, bool}>
     */
    public static function invalidFields(): iterable
    {
        $invalidValues = [
            'notification_id' => ['9001', 9001.5, null],
            'type' => [9001, 1.5, null],
            'text' => [9001, 1.5, null],
            'timestamp' => [9001, 1.5, null],
        ];

        foreach ($invalidValues as $field => $values) {
            yield $field . ' missing' => [$field, null, true];
            foreach ($values as $value) {
                yield $field . ' as ' . get_debug_type($value) . ' ' . json_encode($value) => [$field, $value, false];
            }
        }
    }

    #[DataProvider('invalidFields')]
    public function testRowWithAMissingOrMistypedFieldRaisesAnExplicitBadGatewayError(string $field, mixed $value, bool $missing): void
    {
        $row = self::ROW;
        if ($missing) {
            unset($row[$field]);
        } else {
            $row[$field] = $value;
        }

        try {
            (new CharacterNotificationsService($this->clientReturning([$row])))->getNotifications($this->character());
            self::fail('An incomplete notification row must raise an EsiApiException');
        } catch (EsiApiException $exception) {
            self::assertSame(502, $exception->statusCode);
            self::assertStringContainsString($field, $exception->getMessage());
        }
    }

    public function testRowThatIsNotAnObjectRaisesAnExplicitBadGatewayError(): void
    {
        $this->expectException(EsiApiException::class);

        (new CharacterNotificationsService($this->clientReturning(['garbage'])))->getNotifications($this->character());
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
        $character->setEveToken((new EveToken())->setScopes(['esi-characters.read_notifications.v1']));

        return $character;
    }
}
