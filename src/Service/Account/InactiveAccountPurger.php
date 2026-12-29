<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Entity\User;
use App\Repository\CharacterRepository;
use App\Repository\UserRepository;
use App\Service\Demo\DemoCast;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;

class InactiveAccountPurger
{
    public const string INACTIVITY_PERIOD = '-6 months';

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly CharacterRepository $characterRepository,
        private readonly AccountDeletionService $accountDeletionService,
        private readonly OrphanedCorporationDataPurger $corporationDataPurger,
        private readonly ManagerRegistry $managerRegistry,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function purge(bool $dryRun): InactiveAccountPurgeReport
    {
        $threshold = new \DateTimeImmutable(self::INACTIVITY_PERIOD);
        $inactiveAccounts = $this->userRepository->findInactiveAccounts($threshold, DemoCast::characterIds());

        $deletedAccounts = 0;
        $failedAccounts = 0;
        if (!$dryRun) {
            foreach ($inactiveAccounts as $inactiveAccount) {
                if ($this->delete($inactiveAccount)) {
                    ++$deletedAccounts;
                } else {
                    ++$failedAccounts;
                }
            }
        }

        $corporationRows = $this->corporationDataPurger->purge(
            $this->characterRepository->findCorporationIdsWithActiveCharacter($threshold),
            $dryRun,
        );

        $report = new InactiveAccountPurgeReport($dryRun, $inactiveAccounts, $deletedAccounts, $failedAccounts, $corporationRows);
        $this->logger->info('Inactive account purge completed', [
            'dryRun' => $dryRun,
            'inactiveAccounts' => \count($inactiveAccounts),
            'deletedAccounts' => $deletedAccounts,
            'failedAccounts' => $failedAccounts,
            'corporationRows' => $report->corporationRowsTotal(),
        ]);

        return $report;
    }

    private function delete(InactiveAccount $inactiveAccount): bool
    {
        try {
            $user = $this->userRepository->find($inactiveAccount->userId);
            if (!$user instanceof User) {
                throw new \LogicException('The inactive account no longer exists.');
            }

            $this->accountDeletionService->delete($user);

            return true;
        } catch (\Throwable $exception) {
            $this->logger->error('Inactive account deletion failed', [
                'userId' => $inactiveAccount->userId,
                'error' => $exception->getMessage(),
            ]);
            $this->managerRegistry->resetManager();

            return false;
        }
    }
}
