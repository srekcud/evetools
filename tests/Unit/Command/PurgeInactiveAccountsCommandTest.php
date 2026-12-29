<?php

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Command\PurgeInactiveAccountsCommand;
use App\Dto\Account\InactiveAccount;
use App\Service\Account\InactiveAccountPurgeReport;
use App\Service\Account\InactiveAccountPurger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(PurgeInactiveAccountsCommand::class)]
#[Group('issue-1990')]
final class PurgeInactiveAccountsCommandTest extends TestCase
{
    private const string USER_ID = '0192f2a0-0000-7000-8000-000000000001';

    public function testDryRunListsTheAccountsWithoutDeletingAndSucceeds(): void
    {
        $purger = $this->createMock(InactiveAccountPurger::class);
        $purger->expects(self::once())->method('purge')->with(true)->willReturn(new InactiveAccountPurgeReport(
            true,
            [new InactiveAccount(self::USER_ID, new \DateTimeImmutable('2026-03-01 10:30'), 2)],
            0,
            0,
            ['App\Entity\CachedAsset' => 7],
        ));
        $tester = new CommandTester(new PurgeInactiveAccountsCommand($purger));

        $exitCode = $tester->execute(['--dry-run' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/User\s+Last activity\s+Characters/', $display);
        self::assertMatchesRegularExpression('/' . self::USER_ID . '\s+2026-03-01 10:30\s+2/', $display);
        self::assertMatchesRegularExpression('/Entity\s+Rows/', $display);
        self::assertMatchesRegularExpression('/' . preg_quote('App\\Entity\\CachedAsset', '/') . '\\s+7/', $display);
        self::assertStringContainsString('Dry run: 1 account(s) and 7 corporation row(s) would be deleted.', $display);
        self::assertStringNotContainsString('account(s) deleted,', $display);
    }

    public function testARealRunReportsTheCountsAndSucceedsWhenNoDeletionFailed(): void
    {
        $purger = $this->createMock(InactiveAccountPurger::class);
        $purger->expects(self::once())->method('purge')->with(false)->willReturn(new InactiveAccountPurgeReport(false, [], 3, 0, ['App\Entity\CachedAsset' => 1]));
        $tester = new CommandTester(new PurgeInactiveAccountsCommand($purger));

        $exitCode = $tester->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('3 account(s) deleted, 0 failed, 1 corporation row(s) deleted', $tester->getDisplay());
    }

    public function testARealRunWithAFailedDeletionFails(): void
    {
        $purger = $this->createStub(InactiveAccountPurger::class);
        $purger->method('purge')->willReturn(new InactiveAccountPurgeReport(false, [], 2, 1, []));
        $tester = new CommandTester(new PurgeInactiveAccountsCommand($purger));

        self::assertSame(Command::FAILURE, $tester->execute([]));
    }
}
