<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Account\InactiveAccountPurger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:purge-inactive-accounts',
    description: 'Delete the accounts with no login for 6 months and the corporation data left without an active character'
)]
class PurgeInactiveAccountsCommand extends Command
{
    private const string DRY_RUN_OPTION = 'dry-run';

    public function __construct(
        private readonly InactiveAccountPurger $inactiveAccountPurger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(self::DRY_RUN_OPTION, null, InputOption::VALUE_NONE, 'List what would be deleted without deleting anything');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = $input->getOption(self::DRY_RUN_OPTION) === true;

        $report = $this->inactiveAccountPurger->purge($dryRun);

        $io->table(
            ['User', 'Last activity', 'Characters'],
            array_map(
                static fn ($account): array => [$account->userId, $account->lastActivityAt->format('Y-m-d H:i'), $account->characterCount],
                $report->inactiveAccounts,
            ),
        );
        $io->table(
            ['Entity', 'Rows'],
            array_map(
                static fn (string $entityClass, int $rows): array => [$entityClass, $rows],
                array_keys($report->corporationRowsByEntity),
                array_values($report->corporationRowsByEntity),
            ),
        );

        if ($dryRun) {
            $io->note(sprintf('Dry run: %d account(s) and %d corporation row(s) would be deleted.', \count($report->inactiveAccounts), $report->corporationRowsTotal()));

            return Command::SUCCESS;
        }

        $io->success($report->summary());

        return $report->failedAccounts === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
