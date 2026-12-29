<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Message\PurgeInactiveAccounts;
use App\MessageHandler\PurgeInactiveAccountsHandler;
use App\Dto\Account\InactiveAccount;
use App\Service\Account\InactiveAccountPurgeReport;
use App\Service\Account\InactiveAccountPurger;
use App\Service\Admin\SyncTracker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[CoversClass(PurgeInactiveAccountsHandler::class)]
#[Group('issue-1990')]
final class PurgeInactiveAccountsHandlerTest extends TestCase
{
    private const string SYNC_KEY = 'inactive-accounts-purge';

    /** @var list<array<int, string|null>> */
    private array $trackerCalls = [];

    public function testTheDeletedAndFailedAccountCountsAndTheCorporationRowsAreReportedToTheTracker(): void
    {
        $purger = $this->createMock(InactiveAccountPurger::class);
        $purger->expects(self::once())->method('purge')->with(false)->willReturn(new InactiveAccountPurgeReport(
            false,
            [new InactiveAccount('0192f2a0-0000-7000-8000-000000000001', new \DateTimeImmutable('-8 months'), 2)],
            3,
            1,
            ['App\Entity\CachedAsset' => 10, 'App\Entity\MoonTaxStatement' => 2],
        ));

        $this->invoke($purger);

        self::assertSame(
            [['start', self::SYNC_KEY], ['complete', self::SYNC_KEY, '3 account(s) deleted, 1 failed, 12 corporation row(s) deleted']],
            $this->trackerCalls,
        );
    }

    public function testAFailureOfThePurgeIsTrackedAsAnErrorWithoutBeingRethrown(): void
    {
        $purger = $this->createStub(InactiveAccountPurger::class);
        $purger->method('purge')->willThrowException(new \RuntimeException('database down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with('Inactive account purge failed', ['error' => 'database down']);

        $this->invoke($purger, $logger);

        self::assertSame(
            [['start', self::SYNC_KEY], ['fail', self::SYNC_KEY, 'database down']],
            $this->trackerCalls,
        );
    }

    private function invoke(InactiveAccountPurger $purger, ?LoggerInterface $logger = null): void
    {
        $tracker = $this->createStub(SyncTracker::class);
        $tracker->method('start')->willReturnCallback(function (string $type): void {
            $this->trackerCalls[] = ['start', $type];
        });
        $tracker->method('complete')->willReturnCallback(function (string $type, ?string $message = null): void {
            $this->trackerCalls[] = ['complete', $type, $message];
        });
        $tracker->method('fail')->willReturnCallback(function (string $type, string $message): void {
            $this->trackerCalls[] = ['fail', $type, $message];
        });

        (new PurgeInactiveAccountsHandler($purger, $logger ?? new NullLogger(), $tracker))(new PurgeInactiveAccounts());
    }
}
