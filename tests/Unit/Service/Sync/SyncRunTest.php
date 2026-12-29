<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Sync;

use App\Entity\Character;
use App\Enum\CharacterSyncFailureReason;
use App\Exception\EsiApiException;
use App\Service\Mercure\MercurePublisherService;
use App\Service\Sync\CharacterSyncFailure;
use App\Service\Sync\SyncRun;
use App\Service\Sync\SyncRunFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

#[CoversClass(SyncRun::class)]
#[CoversClass(SyncRunFactory::class)]
#[Group('issue-1943')]
final class SyncRunTest extends TestCase
{
    private const string USER_ID = '0b1f6a52-3d2e-4c61-9a57-5f3f0d0c4a11';
    private const string OTHER_USER_ID = '7c9e6679-7425-40de-944b-e07fc1f90ae7';
    private const string SYNC_TYPE = 'industry-jobs';

    /** @var list<Update> */
    private array $updates = [];

    /** @var list<array{message: string, context: array<string, mixed>}> */
    private array $warnings = [];

    private SyncRunFactory $factory;

    protected function setUp(): void
    {
        $hub = $this->createStub(HubInterface::class);
        $hub->method('publish')->willReturnCallback(function (Update $update): string {
            $this->updates[] = $update;

            return 'id';
        });

        $logger = new class ($this->warnings) extends AbstractLogger {
            /** @param list<array{message: string, context: array<string, mixed>}> $warnings */
            public function __construct(private array &$warnings)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                if ($level === 'warning') {
                    $this->warnings[] = ['message' => (string) $message, 'context' => $context];
                }
            }
        };

        $this->factory = new SyncRunFactory(new MercurePublisherService($hub, $logger), $logger);
    }

    public function testStartingPublishesTheStartedMessageOnTheUserSyncTopic(): void
    {
        $this->factory->startForUser(self::USER_ID, self::SYNC_TYPE, 'Fetching industry jobs...');

        self::assertCount(1, $this->updates);
        self::assertSame(sprintf('/user/%s/sync/%s', self::USER_ID, self::SYNC_TYPE), $this->updates[0]->getTopics()[0]);
        self::assertTrue($this->updates[0]->isPrivate());
        $payload = $this->payloadOf(0);
        self::assertSame('started', $payload['status']);
        self::assertSame(0, $payload['progress']);
        self::assertSame('Fetching industry jobs...', $payload['message']);
        self::assertSame(self::SYNC_TYPE, $payload['syncType']);
    }

    public function testProgressCompletionAndFailureCarryTheirStatusProgressMessageAndData(): void
    {
        $run = $this->factory->startForUser(self::USER_ID, self::SYNC_TYPE, 'Start');

        $run->progress(40, 'Halfway');
        $run->complete('Done', ['count' => 3]);
        $run->fail('Broken', ['failedCharacters' => []]);

        self::assertSame(['in_progress', 40, 'Halfway', null], $this->statusProgressMessageData(1));
        self::assertSame(['completed', 100, 'Done', ['count' => 3]], $this->statusProgressMessageData(2));
        self::assertSame(['error', null, 'Broken', ['failedCharacters' => []]], $this->statusProgressMessageData(3));
    }

    public function testARunWithoutUserPublishesNothing(): void
    {
        $run = $this->factory->startForUser(null, self::SYNC_TYPE, 'Start');

        $run->progress(10, 'Progress');
        $run->complete('Done');
        $run->fail('Broken');

        self::assertSame([], $this->updates);
    }

    public function testEveryRecipientReceivesEveryMessage(): void
    {
        $run = $this->factory->startForRecipients([self::USER_ID, self::OTHER_USER_ID], 'corporation-assets', 'Start');

        $run->complete('Done');

        self::assertCount(4, $this->updates);
        self::assertSame(sprintf('/user/%s/sync/corporation-assets', self::USER_ID), $this->updates[0]->getTopics()[0]);
        self::assertSame(sprintf('/user/%s/sync/corporation-assets', self::OTHER_USER_ID), $this->updates[1]->getTopics()[0]);
        self::assertSame('completed', $this->payloadOf(2)['status']);
        self::assertSame('completed', $this->payloadOf(3)['status']);
    }

    public function testGuardReturnsTheWorkResultWithoutPublishingAnythingMore(): void
    {
        $run = $this->factory->startForUser(self::USER_ID, self::SYNC_TYPE, 'Start');

        $result = $run->guard(static fn (): int => 7);

        self::assertSame(7, $result);
        self::assertCount(1, $this->updates);
    }

    public function testGuardPublishesTheErrorAndRethrowsTheSameException(): void
    {
        $run = $this->factory->startForUser(self::USER_ID, self::SYNC_TYPE, 'Start');
        $failure = new \RuntimeException('ESI is down');

        try {
            $run->guard(static fn (): never => throw $failure);
            self::fail('The failure must be rethrown');
        } catch (\RuntimeException $thrown) {
            self::assertSame($failure, $thrown);
        }

        self::assertSame(['error', null, 'ESI is down', null], $this->statusProgressMessageData(1));
    }

    public function testGuardCanPublishAnotherMessageThanTheExceptionOne(): void
    {
        $run = $this->factory->startForUser(self::USER_ID, self::SYNC_TYPE, 'Start');

        try {
            $run->guard(
                static fn (): never => throw EsiApiException::forbidden('403 from ESI'),
                static fn (\Throwable $failure): string => $failure instanceof EsiApiException ? 'Director role required' : $failure->getMessage(),
            );
            self::fail('The failure must be rethrown');
        } catch (EsiApiException) {
        }

        self::assertSame('Director role required', $this->payloadOf(1)['message']);
    }

    public function testAttemptPublishesTheErrorHandsTheFailureToTheCallerAndDoesNotRethrow(): void
    {
        $run = $this->factory->startForUser(self::USER_ID, self::SYNC_TYPE, 'Start');
        $handled = null;

        $succeeded = $run->attempt(
            static fn (): never => throw new \RuntimeException('Page 2 failed'),
            function (\Throwable $failure) use (&$handled): void {
                $handled = $failure->getMessage();
            },
        );

        self::assertFalse($succeeded);
        self::assertSame('Page 2 failed', $handled);
        self::assertSame(['error', null, 'Page 2 failed', null], $this->statusProgressMessageData(1));
    }

    public function testAttemptReportsSuccessWithoutPublishingAnError(): void
    {
        $run = $this->factory->startForUser(self::USER_ID, self::SYNC_TYPE, 'Start');

        self::assertTrue($run->attempt(static fn (): null => null));
        self::assertCount(1, $this->updates);
    }

    public function testOneCharacterFailingAmongSeveralDoesNotStopTheOthers(): void
    {
        $run = $this->factory->startForUser(self::USER_ID, self::SYNC_TYPE, 'Start');
        $characters = [$this->character('Ada'), $this->character('Brin'), $this->character('Cole')];

        $outcomes = [];
        foreach ($characters as $character) {
            $outcomes[] = $run->isolateCharacter(
                $character,
                'Failed to read the character',
                static fn (): string => $character->getName() === 'Brin'
                    ? throw EsiApiException::fromResponse(503, 'Service unavailable')
                    : 'read ' . $character->getName(),
            );
        }

        self::assertSame('read Ada', $outcomes[0]);
        self::assertSame('read Cole', $outcomes[2]);
        self::assertInstanceOf(CharacterSyncFailure::class, $outcomes[1]);
        self::assertSame('Brin', $outcomes[1]->characterName);
        self::assertSame(CharacterSyncFailureReason::EsiUnavailable, $outcomes[1]->reason);
        self::assertSame(503, $outcomes[1]->statusCode);
        self::assertCount(1, $this->updates);
    }

    public function testACharacterFailureIsLoggedAsAWarningWithItsContext(): void
    {
        $run = $this->factory->startForUser(self::USER_ID, self::SYNC_TYPE, 'Start');

        $run->isolateCharacter(
            $this->character('Brin'),
            'Failed to read the character',
            static fn (): never => throw EsiApiException::fromResponse(503, 'Service unavailable'),
        );

        self::assertCount(1, $this->warnings);
        self::assertSame('Failed to read the character', $this->warnings[0]['message']);
        self::assertSame(['characterName' => 'Brin', 'error' => 'Service unavailable', 'statusCode' => 503], $this->warnings[0]['context']);
    }

    public function testAFailingStepIsRecordedAndTheNextStepStillRuns(): void
    {
        $run = $this->factory->startForUser(self::USER_ID, 'pve', 'Start');
        $ran = [];

        $run->step(10, 'Fetching bounties...', 'bounties', 'Failed to sync bounties', static function () use (&$ran): void {
            $ran[] = 'bounties';
            throw new \RuntimeException('ledger unreadable');
        });
        $run->step(35, 'Fetching loot sales...', 'lootSales', 'Failed to sync loot sales', static function () use (&$ran): void {
            $ran[] = 'lootSales';
        });

        self::assertSame(['bounties', 'lootSales'], $ran);
        self::assertSame(['bounties: ledger unreadable'], $run->stepErrors());
        self::assertSame(['in_progress', 10, 'Fetching bounties...', null], $this->statusProgressMessageData(1));
        self::assertSame(['in_progress', 35, 'Fetching loot sales...', null], $this->statusProgressMessageData(2));
        self::assertCount(3, $this->updates);
    }

    public function testStepErrorsKeepTheOrderInWhichTheyWereAdded(): void
    {
        $run = $this->factory->startForUser(self::USER_ID, 'pve', 'Start');

        $run->step(10, 'First', 'first', 'Failed first', static fn (): never => throw new \RuntimeException('a'));
        $run->addStepErrors(['read error']);
        $run->step(20, 'Second', 'second', 'Failed second', static fn (): never => throw new \RuntimeException('b'));

        self::assertSame(['first: a', 'read error', 'second: b'], $run->stepErrors());
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadOf(int $index): array
    {
        return json_decode($this->updates[$index]->getData(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{0: mixed, 1: mixed, 2: mixed, 3: mixed}
     */
    private function statusProgressMessageData(int $index): array
    {
        $payload = $this->payloadOf($index);

        return [$payload['status'], $payload['progress'], $payload['message'], $payload['data']];
    }

    private function character(string $name): Character
    {
        return (new Character())->setName($name);
    }
}
