<?php

declare(strict_types=1);

namespace App\State\Processor\Pve;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Pve\PveSyncResource;
use App\Repository\UserPveSettingsRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Sync\PveSyncService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * @implements ProcessorInterface<mixed, PveSyncResource>
 */
class SyncPveProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly PveSyncService $pveSyncService,
        private readonly UserPveSettingsRepository $settingsRepository,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PveSyncResource
    {
        $user = $this->authenticatedUser->require();

        if (!$this->pveSyncService->canSync($user)) {
            throw new BadRequestHttpException('No valid ESI tokens available for sync');
        }

        $results = $this->pveSyncService->syncAll($user);
        $settings = $this->settingsRepository->findByUser($user);

        $failedCharacters = $results['failedCharacters'];
        $tokenizedCharacters = $results['tokenizedCharacters'];

        $resource = new PveSyncResource();
        if (PveSyncService::allCharactersFailed($failedCharacters, $tokenizedCharacters)) {
            $resource->status = 'error';
            $resource->message = PveSyncService::allCharactersFailedMessage($tokenizedCharacters);
        } else {
            $resource->status = $failedCharacters > 0 ? 'partial' : 'success';
            $resource->message = sprintf(
                'Synced %d bounties, %d loot sales, %d loot contracts, %d expenses',
                $results['bounties'],
                $results['lootSales'],
                $results['lootContracts'],
                $results['expenses']
            ) . PveSyncService::failedCharactersSuffix($failedCharacters, $tokenizedCharacters);
        }
        $resource->imported = [
            'bounties' => $results['bounties'],
            'lootSales' => $results['lootSales'],
            'lootContracts' => $results['lootContracts'],
            'corpProjects' => $results['corpProjects'],
            'expenses' => $results['expenses'],
        ];
        $resource->lastSyncAt = $settings?->getLastSyncAt()?->format('c');
        $resource->errors = $results['errors'];

        return $resource;
    }
}
