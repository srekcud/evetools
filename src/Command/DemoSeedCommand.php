<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Demo\DemoAccounts;
use App\Service\Demo\DemoCast;
use App\Service\Demo\DemoCorporationSettings;
use App\Service\Demo\DemoFinances;
use App\Service\Demo\DemoIndustry;
use App\Service\Demo\DemoIndustrySeeded;
use App\Service\Demo\DemoMining;
use App\Service\Demo\DemoSkills;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'dev')]
#[AsCommand(
    name: 'app:demo:seed',
    description: 'Seed a fictitious account to record promo videos (dev only)',
)]
class DemoSeedCommand extends Command
{
    private const string HELP = <<<'HELP'
Creates one fictitious user with three characters and the data shown in the promo videos.
Running it again keeps the existing account; --clear deletes it and creates it again.

Prerequisites, in this order:
  make sde-import
  bin/console app:sync-jita-market
  bin/console app:sync-adjusted-prices
  bin/console app:sync-cost-indices
  bin/console app:import-moon-compositions <csv-export-url>

Prints the margin of the completed project and warns when it falls outside 10 to 30 %.
Stop the worker while recording: scheduled ESI syncs would run with the placeholder tokens.
HELP;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DemoAccounts $accounts,
        private readonly DemoIndustry $industry,
        private readonly DemoMining $mining,
        private readonly DemoFinances $finances,
        private readonly DemoCorporationSettings $corporationSettings,
        private readonly DemoSkills $skills,
        private readonly SeedPlanetaryCommand $planetaryCommand,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setHelp(self::HELP)
            ->addOption('clear', null, InputOption::VALUE_NONE, 'Delete the demo data and create it again');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($input->getOption('clear')) {
            $this->accounts->clear();
        }

        $owner = $this->accounts->existingOwner();
        if ($owner !== null) {
            $this->accounts->keepActive($owner);
            $io->note('The demo account already exists, nothing was seeded. Use --clear to recreate it.');
        } else {
            try {
                [$owner, $industry] = $this->entityManager->wrapInTransaction(function () use ($output): array {
                    $world = $this->accounts->create();
                    $this->corporationSettings->seed($world);
                    $this->skills->seed($world);
                    $industry = $this->industry->seed($world);
                    $this->mining->seed($world);
                    $this->finances->seed($world);
                    $this->seedPlanetary($output);

                    return [$world->owner, $industry];
                });
            } catch (\RuntimeException $exception) {
                $io->error($exception->getMessage());

                return Command::FAILURE;
            }
            $io->success('Demo account seeded.');
            $this->reportCompletedMargin($io, $industry);
        }

        $userId = (string) $owner->getId();
        $io->writeln([
            sprintf('Demo user UUID: %s', $userId),
            'Log in:',
            sprintf('  1. bin/console lexik:jwt:generate-token %s --user-class="App\Entity\User"', $userId),
            "  2. In the browser console: localStorage['jwt_token'] = '<token>', then reload.",
        ]);

        return Command::SUCCESS;
    }

    private function reportCompletedMargin(SymfonyStyle $io, DemoIndustrySeeded $industry): void
    {
        $margin = $industry->completedProjectMarginPercent === null ? 'unknown' : sprintf('%.1f %%', $industry->completedProjectMarginPercent);
        if ($industry->hasPlausibleCompletedMargin()) {
            $io->writeln(sprintf('Completed project margin: %s.', $margin));

            return;
        }

        $io->warning(sprintf(
            'Completed project margin: %s, outside %d to %d %%: refresh the Jita prices (app:sync-jita-market), then run --clear.',
            $margin,
            DemoIndustrySeeded::PLAUSIBLE_MARGIN_MIN_PERCENT,
            DemoIndustrySeeded::PLAUSIBLE_MARGIN_MAX_PERCENT,
        ));
    }

    private function seedPlanetary(OutputInterface $output): void
    {
        $exitCode = $this->planetaryCommand->run(
            new ArrayInput(['--character' => array_map(strval(...), array_keys(DemoCast::OWNER_CHARACTERS))]),
            $output,
        );
        if ($exitCode !== Command::SUCCESS) {
            throw new \RuntimeException('Seeding the planetary colonies failed.');
        }
    }
}
