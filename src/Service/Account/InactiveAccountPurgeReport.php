<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Dto\Account\InactiveAccount;

final readonly class InactiveAccountPurgeReport
{
    /**
     * @param list<InactiveAccount>  $inactiveAccounts
     * @param array<string, int>     $corporationRowsByEntity
     */
    public function __construct(
        public bool $dryRun,
        public array $inactiveAccounts,
        public int $deletedAccounts,
        public int $failedAccounts,
        public array $corporationRowsByEntity,
    ) {
    }

    public function corporationRowsTotal(): int
    {
        return array_sum($this->corporationRowsByEntity);
    }

    public function summary(): string
    {
        return sprintf(
            '%d account(s) deleted, %d failed, %d corporation row(s) deleted',
            $this->deletedAccounts,
            $this->failedAccounts,
            $this->corporationRowsTotal(),
        );
    }
}
