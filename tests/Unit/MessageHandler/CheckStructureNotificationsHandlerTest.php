<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Entity\Character;
use App\Entity\User;
use App\Message\CheckStructureNotifications;
use App\MessageHandler\CheckStructureNotificationsHandler;
use App\Repository\CharacterRepository;
use App\Service\Admin\SyncTracker;
use App\Service\Notification\StructureNotificationRelay;
use App\Service\Notification\StructureNotificationRelayReport;
use App\Service\StructureTimer\StructureTimerReminder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Uid\Uuid;

#[CoversClass(CheckStructureNotificationsHandler::class)]
#[Group('issue-2211')]
final class CheckStructureNotificationsHandlerTest extends TestCase
{
    private const string SYNC_KEY = 'structure-notifications';

    public function testEachUserWithAnActiveValidCharacterIsRelayedOnceAndTheMergedReportIsTracked(): void
    {
        $ilyra = $this->user();
        $ilyraMain = $this->characterOf($ilyra, 2_112_211_101, 'Ilyra Castell');
        $ilyraAlt = $this->characterOf($ilyra, 2_112_211_102, 'Ilyra Alt');
        $torvald = $this->user();
        $torvaldMain = $this->characterOf($torvald, 2_112_211_103, 'Torvald Renn');

        $characterRepository = $this->createStub(CharacterRepository::class);
        $characterRepository->method('findActiveWithValidTokens')->willReturn([$ilyraMain, $ilyraAlt, $torvaldMain]);

        $relay = $this->createMock(StructureNotificationRelay::class);
        $relayedUsers = [];
        $relay->expects($this->exactly(2))->method('relayUser')->willReturnCallback(
            function (User $user) use (&$relayedUsers, $ilyra): StructureNotificationRelayReport {
                $relayedUsers[] = $user;

                return $user === $ilyra
                    ? new StructureNotificationRelayReport(relayed: 21, duplicates: 2, stale: 3, ignoredUnknownType: 4, unreadable: 5, characters: 2, failedCharacters: 0)
                    : new StructureNotificationRelayReport(relayed: 100, duplicates: 6, stale: 7, ignoredUnknownType: 8, unreadable: 9, characters: 1, failedCharacters: 1);
            },
        );

        $calls = [];
        (new CheckStructureNotificationsHandler($characterRepository, $relay, $this->createStub(StructureTimerReminder::class), $this->trackerRecordingInto($calls), new NullLogger()))(new CheckStructureNotifications());

        self::assertSame([$ilyra, $torvald], $relayedUsers);
        self::assertSame(['start', self::SYNC_KEY], $calls[0]);
        self::assertCount(2, $calls);
        self::assertSame(['complete', self::SYNC_KEY], \array_slice($calls[1], 0, 2));
        self::assertIsString($calls[1][2]);
        self::assertStringContainsString('121', $calls[1][2]);
        self::assertStringNotContainsString("\n", $calls[1][2]);
    }

    public function testTimerRemindersAndThePurgeOfExitedTimersAreRunEachTickAndCountedInTheSummary(): void
    {
        $characterRepository = $this->createStub(CharacterRepository::class);
        $characterRepository->method('findActiveWithValidTokens')->willReturn([]);
        $relay = $this->createStub(StructureNotificationRelay::class);
        $timerReminder = $this->createMock(StructureTimerReminder::class);
        $timerReminder->expects($this->once())->method('sendDue')->willReturn(7);
        $timerReminder->expects($this->once())->method('purgeExited')->willReturn(3);

        $calls = [];
        (new CheckStructureNotificationsHandler($characterRepository, $relay, $timerReminder, $this->trackerRecordingInto($calls), new NullLogger()))(new CheckStructureNotifications());

        self::assertIsString($calls[1][2]);
        self::assertStringContainsString('7 timer reminders sent, 3 exited timers purged', $calls[1][2]);
    }

    public function testNoActiveCharacterMeansNoRelayAndACompletedRun(): void
    {
        $characterRepository = $this->createStub(CharacterRepository::class);
        $characterRepository->method('findActiveWithValidTokens')->willReturn([]);
        $relay = $this->createMock(StructureNotificationRelay::class);
        $relay->expects($this->never())->method('relayUser');

        $calls = [];
        (new CheckStructureNotificationsHandler($characterRepository, $relay, $this->createStub(StructureTimerReminder::class), $this->trackerRecordingInto($calls), new NullLogger()))(new CheckStructureNotifications());

        self::assertSame([['start', self::SYNC_KEY], ['complete', self::SYNC_KEY]], array_map(static fn (array $call): array => \array_slice($call, 0, 2), $calls));
    }

    public function testAFailureIsTrackedThenRethrown(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, 2_112_211_104, 'Ilyra Castell');
        $characterRepository = $this->createStub(CharacterRepository::class);
        $characterRepository->method('findActiveWithValidTokens')->willReturn([$character]);
        $relay = $this->createStub(StructureNotificationRelay::class);
        $relay->method('relayUser')->willThrowException(new \RuntimeException('receipt flush failed'));

        $calls = [];
        try {
            (new CheckStructureNotificationsHandler($characterRepository, $relay, $this->createStub(StructureTimerReminder::class), $this->trackerRecordingInto($calls), new NullLogger()))(new CheckStructureNotifications());
            self::fail('The handler must rethrow the failure');
        } catch (\RuntimeException $failure) {
            self::assertSame('receipt flush failed', $failure->getMessage());
        }

        self::assertSame([['start', self::SYNC_KEY], ['fail', self::SYNC_KEY, 'receipt flush failed']], $calls);
    }

    private function user(): User
    {
        $user = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, Uuid::v4());

        return $user;
    }

    private function characterOf(User $user, int $eveCharacterId, string $name): Character
    {
        $character = (new Character())->setEveCharacterId($eveCharacterId)->setName($name);
        $user->addCharacter($character);

        return $character;
    }

    /** @param list<array<int, string|null>> $calls */
    private function trackerRecordingInto(array &$calls): SyncTracker
    {
        $tracker = $this->createStub(SyncTracker::class);
        $tracker->method('start')->willReturnCallback(static function (string $type) use (&$calls): void {
            $calls[] = ['start', $type];
        });
        $tracker->method('complete')->willReturnCallback(static function (string $type, ?string $message = null) use (&$calls): void {
            $calls[] = ['complete', $type, $message];
        });
        $tracker->method('fail')->willReturnCallback(static function (string $type, string $message) use (&$calls): void {
            $calls[] = ['fail', $type, $message];
        });

        return $tracker;
    }
}
