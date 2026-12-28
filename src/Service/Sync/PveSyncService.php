<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Entity\Character;
use App\Entity\PveIncome;
use App\Entity\PveExpense;
use App\Entity\User;
use App\Enum\PveIncomeType;
use App\Entity\UserPveSettings;
use App\Repository\PveExpenseRepository;
use App\Repository\PveIncomeRepository;
use App\Repository\UserPveSettingsRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\Mercure\MercurePublisherService;
use App\Service\Pve\CorpProjectContribution;
use App\Service\Pve\CorpProjectContributionReader;
use App\Service\UnknownTypeName;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

class PveSyncService implements ResetInterface
{
    private const BOUNTY_REF_TYPES = [
        'bounty_prizes' => PveIncomeType::Bounty,
        'ess_escrow_transfer' => PveIncomeType::Ess,
        'agent_mission_reward' => PveIncomeType::Mission,
        'agent_mission_time_bonus_reward' => PveIncomeType::Mission,
    ];

    private const SYNC_INTERVAL_MINUTES = 15;
    private const DEFAULT_DAYS_TO_SYNC = 30;
    private const MAX_DESCRIPTION_LENGTH = 250;

    /** @var array<int, string> */
    private array $typeNameCache = [];

    /**
     * EVE character IDs that failed at least one step of the current syncAll.
     *
     * @var array<int, true>
     */
    private array $failedCharacterIds = [];

    /** @var list<string> */
    private array $corpProjectReadErrors = [];

    public function __construct(
        private readonly EsiClient $esiClient,
        private readonly TokenManager $tokenManager,
        private readonly PveIncomeRepository $incomeRepository,
        private readonly PveExpenseRepository $expenseRepository,
        private readonly UserPveSettingsRepository $settingsRepository,
        private readonly InvTypeRepository $invTypeRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly MercurePublisherService $mercurePublisher,
        private readonly CorpProjectContributionReader $corpProjectContributionReader,
    ) {
    }

    private function getTypeName(int $typeId): string
    {
        if (!isset($this->typeNameCache[$typeId])) {
            $type = $this->invTypeRepository->find($typeId);
            $this->typeNameCache[$typeId] = $type?->getTypeName() ?? UnknownTypeName::label($typeId);
        }
        return $this->typeNameCache[$typeId];
    }

    public function shouldSync(User $user): bool
    {
        $settings = $this->settingsRepository->findByUser($user);

        if ($settings === null || !$settings->isAutoSyncEnabled()) {
            return false;
        }

        $lastSync = $settings->getLastSyncAt();
        if ($lastSync === null) {
            return true;
        }

        $minutesSinceSync = (time() - $lastSync->getTimestamp()) / 60;
        return $minutesSinceSync >= self::SYNC_INTERVAL_MINUTES;
    }

    public function canSync(User $user): bool
    {
        foreach ($user->getCharacters() as $character) {
            $token = $character->getEveToken();
            if ($token !== null) {
                return true;
            }
        }
        return false;
    }

    /** The sync is a failure, not a partial success, when no character with a token could be synced */
    public static function allCharactersFailed(int $failedCharacters, int $tokenizedCharacters): bool
    {
        return $failedCharacters > 0 && $failedCharacters === $tokenizedCharacters;
    }

    public static function allCharactersFailedMessage(int $tokenizedCharacters): string
    {
        return sprintf('Sync failed for all %d characters', $tokenizedCharacters);
    }

    /** Appended to the success message when some, but not all, characters failed; empty otherwise */
    public static function failedCharactersSuffix(int $failedCharacters, int $tokenizedCharacters): string
    {
        if ($failedCharacters === 0) {
            return '';
        }

        return sprintf(' (%d of %d characters failed)', $failedCharacters, $tokenizedCharacters);
    }

    /**
     * @return array{bounties: int, lootSales: int, lootContracts: int, corpProjects: int, expenses: int, errors: list<string>, failedCharacters: int, tokenizedCharacters: int}
     */
    public function syncAll(User $user): array
    {
        $userId = $user->getId()?->toRfc4122();

        $this->failedCharacterIds = [];
        $this->corpProjectReadErrors = [];
        $tokenizedCharacters = 0;
        foreach ($user->getCharacters() as $character) {
            if ($character->getEveToken() !== null) {
                $tokenizedCharacters++;
            }
        }

        $results = [
            'bounties' => 0,
            'lootSales' => 0,
            'lootContracts' => 0,
            'corpProjects' => 0,
            'expenses' => 0,
            'errors' => [],
            'failedCharacters' => 0,
            'tokenizedCharacters' => $tokenizedCharacters,
        ];

        // Notify sync started
        if ($userId !== null) {
            $this->mercurePublisher->syncStarted($userId, 'pve', 'Syncing PVE data...');
        }

        try {
            try {
                if ($userId !== null) {
                    $this->mercurePublisher->syncProgress($userId, 'pve', 10, 'Fetching bounties...');
                }
                $results['bounties'] = $this->syncWalletJournal($user);
            } catch (\Throwable $e) {
                $results['errors'][] = 'bounties: ' . $e->getMessage();
                $this->logger->error('Failed to sync bounties', ['error' => $e->getMessage()]);
            }

            try {
                if ($userId !== null) {
                    $this->mercurePublisher->syncProgress($userId, 'pve', 35, 'Fetching loot sales...');
                }
                $results['lootSales'] = $this->syncLootSalesFromTransactions($user);
            } catch (\Throwable $e) {
                $results['errors'][] = 'lootSales: ' . $e->getMessage();
                $this->logger->error('Failed to sync loot sales', ['error' => $e->getMessage()]);
            }

            try {
                if ($userId !== null) {
                    $this->mercurePublisher->syncProgress($userId, 'pve', 60, 'Analyzing loot contracts...');
                }
                $results['lootContracts'] = $this->syncLootFromContracts($user);
            } catch (\Throwable $e) {
                $results['errors'][] = 'lootContracts: ' . $e->getMessage();
                $this->logger->error('Failed to sync loot contracts', ['error' => $e->getMessage()]);
            }

            try {
                if ($userId !== null) {
                    $this->mercurePublisher->syncProgress($userId, 'pve', 75, 'Fetching corporation projects...');
                }
                $results['corpProjects'] = $this->syncCorpProjectContributions($user);
            } catch (\Throwable $e) {
                $results['errors'][] = 'corpProjects: ' . $e->getMessage();
                $this->logger->error('Failed to sync corporation projects', ['error' => $e->getMessage()]);
            }
            array_push($results['errors'], ...$this->corpProjectReadErrors);

            try {
                if ($userId !== null) {
                    $this->mercurePublisher->syncProgress($userId, 'pve', 85, 'Fetching expenses...');
                }
                $results['expenses'] = $this->syncExpensesFromTransactions($user);
            } catch (\Throwable $e) {
                $results['errors'][] = 'expenses: ' . $e->getMessage();
                $this->logger->error('Failed to sync expenses', ['error' => $e->getMessage()]);
            }

            $failedCharacters = $this->countFailedCharacters();
            $results['failedCharacters'] = $failedCharacters;

            if (self::allCharactersFailed($failedCharacters, $tokenizedCharacters)) {
                // Not rethrown and last sync time untouched: the next scheduled run retries
                if ($userId !== null) {
                    $this->mercurePublisher->syncError($userId, 'pve', self::allCharactersFailedMessage($tokenizedCharacters));
                }

                return $results;
            }

            // Update last sync time
            $settings = $this->settingsRepository->getOrCreate($user);
            $settings->setLastSyncAt(new \DateTimeImmutable());
            $this->entityManager->flush();

            // Notify sync completed
            if ($userId !== null) {
                $totalImported = $results['bounties'] + $results['lootSales'] + $results['lootContracts'] + $results['expenses'];
                $message = sprintf(
                    '%d bounties, %d sales, %d contracts, %d expenses',
                    $results['bounties'],
                    $results['lootSales'],
                    $results['lootContracts'],
                    $results['expenses']
                ) . self::failedCharactersSuffix($failedCharacters, $tokenizedCharacters);
                $this->mercurePublisher->syncCompleted($userId, 'pve', $message, [
                    'bounties' => $results['bounties'],
                    'lootSales' => $results['lootSales'],
                    'lootContracts' => $results['lootContracts'],
                    'corpProjects' => $results['corpProjects'],
                    'expenses' => $results['expenses'],
                    'totalImported' => $totalImported,
                    'errors' => count($results['errors']),
                    'failedCharacters' => $failedCharacters,
                ]);
            }

            return $results;
        } catch (\Throwable $e) {
            if ($userId !== null) {
                $this->mercurePublisher->syncError($userId, 'pve', $e->getMessage());
            }
            throw $e;
        }
    }

    public function syncWalletJournal(User $user): int
    {
        $importedIds = $this->incomeRepository->getImportedJournalEntryIds($user);
        $importedIdsSet = array_flip($importedIds);

        $from = new \DateTimeImmutable('-' . self::DEFAULT_DAYS_TO_SYNC . ' days');
        $imported = 0;

        foreach ($user->getCharacters() as $character) {
            $token = $character->getEveToken();
            if ($token === null) {
                continue;
            }

            try {
                $this->tokenManager->getValidAccessToken($token);

                $journal = $this->esiClient->getPaginated(
                    "/characters/{$character->getEveCharacterId()}/wallet/journal/",
                    $token
                );

                foreach ($journal as $entry) {
                    $refType = $entry['ref_type'] ?? '';
                    if (!isset(self::BOUNTY_REF_TYPES[$refType])) {
                        continue;
                    }

                    $entryId = (int) $entry['id'];
                    if (isset($importedIdsSet[$entryId])) {
                        continue;
                    }

                    $entryDate = new \DateTimeImmutable($entry['date']);
                    if ($entryDate < $from) {
                        continue;
                    }

                    $amount = (float) ($entry['amount'] ?? 0);
                    if ($amount <= 0) {
                        continue;
                    }

                    $income = new PveIncome();
                    $income->setUser($user);
                    $income->setType(self::BOUNTY_REF_TYPES[$refType]);
                    $income->setDescription($this->formatBountyDescription($entry, $character->getName()));
                    $income->setAmount($amount);
                    $income->setDate($entryDate);
                    $income->setJournalEntryId($entryId);
                    $income->setCharacterId($character->getEveCharacterId());

                    $this->entityManager->persist($income);
                    $importedIdsSet[$entryId] = true;
                    $imported++;
                }
            } catch (\Throwable $e) {
                $this->recordCharacterFailure($character, 'Failed to sync journal for character', $e);
            }
        }

        if ($imported > 0) {
            $this->entityManager->flush();
        }

        $this->logger->info('Synced wallet journal', ['user' => $user->getId(), 'imported' => $imported]);
        return $imported;
    }

    public function syncLootSalesFromTransactions(User $user): int
    {
        $settings = $this->settingsRepository->findByUser($user);
        if ($settings === null) {
            return 0;
        }

        $lootTypeIds = $settings->getLootTypeIds();
        if (empty($lootTypeIds)) {
            return 0;
        }

        $importedIds = $this->incomeRepository->getImportedTransactionIds($user);
        $importedIdsSet = array_flip($importedIds);
        $declinedIds = array_flip($settings->getDeclinedLootSaleTransactionIds());

        $from = new \DateTimeImmutable('-' . self::DEFAULT_DAYS_TO_SYNC . ' days');
        $imported = 0;

        foreach ($user->getCharacters() as $character) {
            $token = $character->getEveToken();
            if ($token === null) {
                continue;
            }

            try {
                $this->tokenManager->getValidAccessToken($token);

                $transactions = $this->esiClient->get(
                    "/characters/{$character->getEveCharacterId()}/wallet/transactions/",
                    $token
                );

                foreach ($transactions as $transaction) {
                    // Only sell transactions
                    if ($transaction['is_buy'] ?? true) {
                        continue;
                    }

                    $typeId = $transaction['type_id'] ?? 0;
                    if (!in_array($typeId, $lootTypeIds, true)) {
                        continue;
                    }

                    $transactionId = (int) $transaction['transaction_id'];
                    if (isset($importedIdsSet[$transactionId]) || isset($declinedIds[$transactionId])) {
                        continue;
                    }

                    $transactionDate = new \DateTimeImmutable($transaction['date']);
                    if ($transactionDate < $from) {
                        continue;
                    }

                    $quantity = (int) ($transaction['quantity'] ?? 1);
                    $unitPrice = (float) ($transaction['unit_price'] ?? 0);
                    $totalAmount = $quantity * $unitPrice;

                    if ($totalAmount <= 0) {
                        continue;
                    }

                    $income = new PveIncome();
                    $income->setUser($user);
                    $income->setType(PveIncomeType::LootSale);
                    $income->setDescription("{$quantity}x " . $this->getTypeName($typeId));
                    $income->setAmount($totalAmount);
                    $income->setDate($transactionDate);
                    $income->setTransactionId($transactionId);
                    $income->setCharacterId($character->getEveCharacterId());

                    $this->entityManager->persist($income);
                    $importedIdsSet[$transactionId] = true;
                    $imported++;
                }
            } catch (\Throwable $e) {
                $this->recordCharacterFailure($character, 'Failed to sync transactions for character', $e);
            }
        }

        if ($imported > 0) {
            $this->entityManager->flush();
        }

        $this->logger->info('Synced loot sales', ['user' => $user->getId(), 'imported' => $imported]);
        return $imported;
    }

    public function syncLootFromContracts(User $user): int
    {
        $importedIds = $this->incomeRepository->getImportedContractIds($user);
        $importedIdsSet = array_flip($importedIds);

        $settings = $this->settingsRepository->findByUser($user);
        $declinedIds = array_flip($settings?->getDeclinedContractIds() ?? []);

        // Combine default PVE loot types with user's custom loot types
        $userLootTypeIds = $settings?->getLootTypeIds() ?? [];
        $pveLootTypeIds = array_unique(array_merge(UserPveSettings::PVE_LOOT_TYPE_IDS, $userLootTypeIds));

        $from = new \DateTimeImmutable('-' . self::DEFAULT_DAYS_TO_SYNC . ' days');
        $imported = 0;

        foreach ($user->getCharacters() as $character) {
            $token = $character->getEveToken();
            if ($token === null) {
                continue;
            }

            try {
                $this->tokenManager->getValidAccessToken($token);

                $characterId = $character->getEveCharacterId();
                $contracts = $this->esiClient->getPaginated(
                    "/characters/{$characterId}/contracts/",
                    $token
                );

                foreach ($contracts as $contract) {
                    $contractId = (int) $contract['contract_id'];

                    if (isset($importedIdsSet[$contractId]) || isset($declinedIds[$contractId])) {
                        continue;
                    }

                    // Only finished item_exchange contracts where we are the issuer
                    if (($contract['type'] ?? '') !== 'item_exchange') {
                        continue;
                    }
                    if (!in_array($contract['status'] ?? '', ['finished', 'completed'], true)) {
                        continue;
                    }
                    if (($contract['issuer_id'] ?? 0) !== $characterId) {
                        continue;
                    }

                    $completedDate = new \DateTimeImmutable($contract['date_completed'] ?? $contract['date_issued']);
                    if ($completedDate < $from) {
                        continue;
                    }

                    // Get contract items
                    $items = $this->esiClient->get(
                        "/characters/{$characterId}/contracts/{$contractId}/items/",
                        $token
                    );

                    // Count loot items (included items that we gave away)
                    $lootCount = 0;
                    $lootNames = [];

                    foreach ($items as $item) {
                        $typeId = $item['type_id'] ?? 0;
                        $isIncluded = $item['is_included'] ?? false;
                        $quantity = (int) ($item['quantity'] ?? 1);

                        if ($isIncluded && in_array($typeId, $pveLootTypeIds, true)) {
                            $lootCount += $quantity;
                            $typeName = $this->getTypeName($typeId);
                            if (!isset($lootNames[$typeName])) {
                                $lootNames[$typeName] = 0;
                            }
                            $lootNames[$typeName] += $quantity;
                        }
                    }

                    if ($lootCount === 0) {
                        continue;
                    }

                    // Only auto-import contracts with a real price set
                    // 0 ISK contracts will be shown in scan-loot-contracts for manual price entry
                    $contractPrice = (float) ($contract['price'] ?? 0);
                    if ($contractPrice <= 0) {
                        continue;
                    }

                    $totalAmount = $contractPrice;

                    // Build description
                    $descParts = [];
                    foreach ($lootNames as $name => $qty) {
                        $descParts[] = "{$qty}x {$name}";
                    }
                    $description = $this->truncateDescription(implode(', ', $descParts));

                    $income = new PveIncome();
                    $income->setUser($user);
                    $income->setType(PveIncomeType::LootContract);
                    $income->setDescription($description);
                    $income->setAmount($totalAmount);
                    $income->setDate($completedDate);
                    $income->setContractId($contractId);
                    $income->setCharacterId($character->getEveCharacterId());

                    $this->entityManager->persist($income);
                    $importedIdsSet[$contractId] = true;
                    $imported++;
                }
            } catch (\Throwable $e) {
                $this->recordCharacterFailure($character, 'Failed to sync loot contracts for character', $e);
            }
        }

        if ($imported > 0) {
            $this->entityManager->flush();
        }

        $this->logger->info('Synced loot contracts', ['user' => $user->getId(), 'imported' => $imported]);
        return $imported;
    }

    public function syncCorpProjectContributions(User $user): int
    {
        $this->corpProjectReadErrors = [];
        $from = new \DateTimeImmutable('-' . self::DEFAULT_DAYS_TO_SYNC . ' days');
        $reading = $this->corpProjectContributionReader->read($user, $from);

        foreach ($reading->errors as $error) {
            $summary = 'corpProjects: ' . $error->summary();
            $this->corpProjectReadErrors[] = $summary;
            $this->logger->warning('Failed to read corporation project contributions', ['error' => $summary]);
        }

        $imported = 0;

        foreach ($reading->contributions as $contribution) {
            $amount = $contribution->pendingValue();
            if ($amount === null || $amount <= 0) {
                continue;
            }

            $typeName = $contribution->typeId > 0
                ? $this->getTypeName($contribution->typeId)
                : CorpProjectContribution::UNTYPED_LABEL;

            $income = new PveIncome();
            $income->setUser($user);
            $income->setType(PveIncomeType::CorpProject);
            $income->setDescription($this->truncateDescription("{$contribution->projectName}: {$contribution->pendingQuantity()}x {$typeName}"));
            $income->setAmount($amount);
            $income->setDate($contribution->contributedAt);
            $income->setTransactionId($contribution->trackingId());
            $income->setCorpProjectId($contribution->projectId);
            $income->setCorpProjectCharacterId($contribution->characterId);
            $income->setCharacterId($contribution->characterId);
            $income->setCorpProjectQuantity($contribution->pendingQuantity());

            $this->entityManager->persist($income);
            $imported++;
        }

        if ($imported > 0) {
            $this->entityManager->flush();
        }

        $this->logger->info('Synced corporation project contributions', ['user' => $user->getId(), 'imported' => $imported]);

        return $imported;
    }

    public function syncExpensesFromTransactions(User $user): int
    {
        $settings = $this->settingsRepository->findByUser($user);
        if ($settings === null) {
            return 0;
        }

        $ammoTypeIds = $settings->getAmmoTypeIds();
        if (empty($ammoTypeIds)) {
            return 0;
        }

        $importedIds = $this->expenseRepository->getImportedTransactionIds($user);
        $importedIdsSet = array_flip($importedIds);
        $declinedIds = array_flip($settings->getDeclinedTransactionIds());

        $from = new \DateTimeImmutable('-' . self::DEFAULT_DAYS_TO_SYNC . ' days');
        $imported = 0;

        foreach ($user->getCharacters() as $character) {
            $token = $character->getEveToken();
            if ($token === null) {
                continue;
            }

            try {
                $this->tokenManager->getValidAccessToken($token);

                $transactions = $this->esiClient->get(
                    "/characters/{$character->getEveCharacterId()}/wallet/transactions/",
                    $token
                );

                foreach ($transactions as $transaction) {
                    // Only buy transactions
                    if (!($transaction['is_buy'] ?? false)) {
                        continue;
                    }

                    $typeId = $transaction['type_id'] ?? 0;
                    if (!in_array($typeId, $ammoTypeIds, true)) {
                        continue;
                    }

                    $transactionId = (int) $transaction['transaction_id'];
                    if (isset($importedIdsSet[$transactionId]) || isset($declinedIds[$transactionId])) {
                        continue;
                    }

                    $transactionDate = new \DateTimeImmutable($transaction['date']);
                    if ($transactionDate < $from) {
                        continue;
                    }

                    $quantity = (int) ($transaction['quantity'] ?? 1);
                    $unitPrice = (float) ($transaction['unit_price'] ?? 0);
                    $totalAmount = $quantity * $unitPrice;

                    if ($totalAmount <= 0) {
                        continue;
                    }

                    $expense = new PveExpense();
                    $expense->setUser($user);
                    $expense->setType(PveExpense::TYPE_AMMO);
                    $expense->setDescription("{$quantity}x " . $this->getTypeName($typeId));
                    $expense->setAmount($totalAmount);
                    $expense->setDate($transactionDate);
                    $expense->setTransactionId($transactionId);
                    $expense->setCharacterId($character->getEveCharacterId());

                    $this->entityManager->persist($expense);
                    $importedIdsSet[$transactionId] = true;
                    $imported++;
                }
            } catch (\Throwable $e) {
                $this->recordCharacterFailure($character, 'Failed to sync expense transactions for character', $e);
            }
        }

        if ($imported > 0) {
            $this->entityManager->flush();
        }

        $this->logger->info('Synced expenses', ['user' => $user->getId(), 'imported' => $imported]);
        return $imported;
    }

    /** Read through a method: the step calls fill the property, which static analysis would otherwise see as still empty */
    private function truncateDescription(string $description): string
    {
        if (strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            return substr($description, 0, self::MAX_DESCRIPTION_LENGTH - 3) . '...';
        }

        return $description;
    }

    private function countFailedCharacters(): int
    {
        return count($this->failedCharacterIds);
    }

    private function recordCharacterFailure(Character $character, string $logMessage, \Throwable $e): void
    {
        $this->logger->warning($logMessage, [
            'character' => $character->getName(),
            'error' => $e->getMessage(),
        ]);

        $this->failedCharacterIds[$character->getEveCharacterId()] = true;
    }

    /** @param array<string, mixed> $entry */
    private function formatBountyDescription(array $entry, string $characterName): string
    {
        $refType = $entry['ref_type'] ?? 'unknown';
        $label = match ($refType) {
            'bounty_prizes' => 'Bounty',
            'ess_escrow_transfer' => 'ESS',
            'agent_mission_reward' => 'Mission Reward',
            'agent_mission_time_bonus_reward' => 'Mission Bonus',
            default => $refType,
        };

        return "{$label} - {$characterName}";
    }

    public function reset(): void
    {
        $this->typeNameCache = [];
        $this->failedCharacterIds = [];
        $this->corpProjectReadErrors = [];
    }
}
