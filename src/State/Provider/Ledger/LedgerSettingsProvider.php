<?php

declare(strict_types=1);

namespace App\State\Provider\Ledger;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Ledger\LedgerSettingsResource;
use App\Repository\UserLedgerSettingsRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<LedgerSettingsResource>
 */
class LedgerSettingsProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly UserLedgerSettingsRepository $settingsRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): LedgerSettingsResource
    {
        $user = $this->authenticatedUser->require();

        $settings = $this->settingsRepository->getOrCreate($user);

        $resource = new LedgerSettingsResource();
        $resource->corpProjectAccounting = $settings->getCorpProjectAccounting();
        $resource->autoSyncEnabled = $settings->isAutoSyncEnabled();
        $resource->lastMiningSyncAt = $settings->getLastMiningSyncAt()?->format('c');
        $resource->excludedTypeIds = $settings->getExcludedTypeIds();
        $resource->defaultSoldTypeIds = $settings->getDefaultSoldTypeIds();
        $resource->updatedAt = $settings->getUpdatedAt()->format('c');

        return $resource;
    }
}
