<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Constant\EveConstants;
use App\Dto\AssetDto;
use App\Entity\CachedAsset;
use App\Entity\Character;
use App\Exception\EsiApiException;
use App\Repository\CachedAssetRepository;
use App\Repository\CharacterRepository;
use App\Service\Assets\AssetSyncChangeRecorder;
use App\Service\ESI\AssetsService;
use App\Service\ESI\CorporationRoleReader;
use App\Service\ESI\CorporationService;
use App\Service\Industry\Project\ContainerDeliveryConfirmer;
use App\Service\Industry\Project\MissingProjectContainerNotifier;
use App\Service\Industry\Project\ProjectContainerLocator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

class AssetsSyncService
{
    public const string DIRECTOR_REQUIRED_MESSAGE = 'Corporation assets cannot be read: a character holding the Director role of the corporation must be connected with the corporation assets and corporation roles scopes';
    private const SYNC_INTERVAL_MINUTES = 30;

    public function __construct(
        private readonly AssetsService $assetsService,
        private readonly CorporationService $corporationService,
        private readonly CachedAssetRepository $cachedAssetRepository,
        private readonly CharacterRepository $characterRepository,
        private readonly CorporationRoleReader $corporationRoleReader,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly SyncRunFactory $syncRuns,
        private readonly AssetSyncChangeRecorder $changeRecorder,
        private readonly ContainerDeliveryConfirmer $containerDeliveryConfirmer,
        private readonly MissingProjectContainerNotifier $missingProjectContainerNotifier,
        private readonly ProjectContainerLocator $projectContainerLocator,
    ) {
    }

    public function syncCharacterAssets(Character $character): void
    {
        $run = $this->syncRuns->startForUser($character->getUser()?->getId()?->toRfc4122(), 'character-assets', 'Fetching character assets...');

        $run->guard(function () use ($character, $run): void {
            // Fetch before deleting: an ESI failure must keep the cached assets
            $assets = $this->assetsService->getCharacterAssets($character);

            $previousAssets = $this->cachedAssetRepository->findByCharacter($character);
            $this->cachedAssetRepository->deleteByCharacter($character);

            $run->progress(50, sprintf('Processing %d assets...', count($assets)));

            // Cache the assets
            $cachedAssets = [];
            foreach ($assets as $assetDto) {
                $cachedAsset = new CachedAsset();
                $cachedAsset->setItemId($assetDto->itemId);
                $cachedAsset->setTypeId($assetDto->typeId);
                $cachedAsset->setTypeName($assetDto->typeName);
                $cachedAsset->setQuantity($assetDto->quantity);
                $cachedAsset->setLocationId($assetDto->locationId);
                $cachedAsset->setLocationName($assetDto->locationName);
                $cachedAsset->setLocationType($assetDto->locationType);
                $cachedAsset->setLocationFlag($assetDto->locationFlag);
                $cachedAsset->setSolarSystemId($assetDto->solarSystemId);
                $cachedAsset->setSolarSystemName($assetDto->solarSystemName);
                $cachedAsset->setItemName($assetDto->itemName);
                $cachedAsset->setIsSingleton($assetDto->isSingleton);
                $cachedAsset->setCharacter($character);
                $cachedAsset->setIsCorporationAsset(false);

                $this->entityManager->persist($cachedAsset);
                $cachedAssets[] = $cachedAsset;
            }

            $this->changeRecorder->recordForCharacter($character, $previousAssets, $cachedAssets, new \DateTimeImmutable());

            // Update character last sync time
            $character->updateLastSync();

            $this->entityManager->flush();

            $this->publishCompletion($run, count($assets));
        });
    }

    private function publishCompletion(SyncRun $run, int $assetCount): void
    {
        $rejectedNameBatches = $this->assetsService->lastNameBatchFailures();

        if ($rejectedNameBatches === 0) {
            $run->complete('Sync completed', ['count' => $assetCount]);

            return;
        }

        $run->complete(
            sprintf('Sync completed, item name batches rejected by ESI: %d', $rejectedNameBatches),
            ['count' => $assetCount, 'nameBatchFailures' => $rejectedNameBatches],
        );
    }

    /**
     * Sync corporation assets using a specific character's token.
     * The character must have the required scope and Director role.
     */
    public function syncCorporationAssets(Character $character, ?string $requestedByUserId = null): void
    {
        $corporationId = $character->getCorporationId();
        $recipientUserIds = CorporationSyncRecipients::of($character, $requestedByUserId);

        $run = $this->syncRuns->startForRecipients($recipientUserIds, 'corporation-assets', 'Fetching corporation assets...');

        $run->guard(function () use ($character, $corporationId, $run): void {
            // Fetch before deleting: an ESI failure must keep the cached assets
            $divisions = $this->corporationService->getDivisions($character);
            $assets = $this->assetsService->getCorporationAssets($character);

            $previousAssets = $this->cachedAssetRepository->findByCorporationId($corporationId);
            $this->cachedAssetRepository->deleteByCorporationId($corporationId);

            $run->progress(50, sprintf('Processing %d assets...', count($assets)));

            $assetsByItemId = [];
            foreach ($assets as $assetDto) {
                $assetsByItemId[$assetDto->itemId] = $assetDto;
            }

            // Cache the assets with division names
            $cachedAssets = [];
            foreach ($assets as $assetDto) {
                $cachedAsset = new CachedAsset();
                $cachedAsset->setItemId($assetDto->itemId);
                $cachedAsset->setTypeId($assetDto->typeId);
                $cachedAsset->setTypeName($assetDto->typeName);
                $cachedAsset->setQuantity($assetDto->quantity);
                $cachedAsset->setLocationId($assetDto->locationId);
                $cachedAsset->setLocationName($assetDto->locationName);
                $cachedAsset->setLocationType($assetDto->locationType);
                $cachedAsset->setLocationFlag($assetDto->locationFlag);
                $cachedAsset->setSolarSystemId($assetDto->solarSystemId);
                $cachedAsset->setSolarSystemName($assetDto->solarSystemName);
                $cachedAsset->setItemName($assetDto->itemName);
                $cachedAsset->setIsSingleton($assetDto->isSingleton);
                $cachedAsset->setCorporationId($corporationId);
                $cachedAsset->setIsCorporationAsset(true);

                $divisionNumber = $this->resolveDivisionNumber($assetDto, $assetsByItemId);
                if ($divisionNumber !== null && isset($divisions[$divisionNumber])) {
                    $cachedAsset->setDivisionName($divisions[$divisionNumber]);
                }

                $this->entityManager->persist($cachedAsset);
                $cachedAssets[] = $cachedAsset;
            }

            $this->changeRecorder->recordForCorporation($corporationId, $previousAssets, $cachedAssets, new \DateTimeImmutable());

            $this->entityManager->flush();

            $this->publishCompletion($run, count($assets));

            $this->locateProjectContainers($corporationId);
            $this->confirmContainerDeliveries($corporationId);
            $this->notifyMissingProjectContainers($corporationId);
        }, fn (\Throwable $failure): string => $this->failureMessageForgettingRevokedRoles($corporationId, $failure));
    }

    private function failureMessageForgettingRevokedRoles(int $corporationId, \Throwable $failure): string
    {
        if ($failure instanceof EsiApiException && $failure->statusCode === Response::HTTP_FORBIDDEN) {
            $this->corporationRoleReader->forget($corporationId, []);

            return self::DIRECTOR_REQUIRED_MESSAGE;
        }

        return $failure->getMessage();
    }

    private function locateProjectContainers(int $corporationId): void
    {
        try {
            $this->projectContainerLocator->locateOpenProjectsOfCorporation($corporationId);
        } catch (\Throwable $e) {
            $this->logger->error('Project container location failed after the corporation assets sync', [
                'corporationId' => $corporationId,
                'exception' => $e,
            ]);
        }
    }

    private function confirmContainerDeliveries(int $corporationId): void
    {
        try {
            $this->containerDeliveryConfirmer->confirmOpenProjectsOfCorporation($corporationId);
        } catch (\Throwable $e) {
            $this->logger->error('Container delivery confirmation failed after the corporation assets sync', [
                'corporationId' => $corporationId,
                'exception' => $e,
            ]);
        }
    }

    private function notifyMissingProjectContainers(int $corporationId): void
    {
        try {
            $this->missingProjectContainerNotifier->notifyOpenProjectsOfCorporation($corporationId);
        } catch (\Throwable $e) {
            $this->logger->error('Missing project container notification failed after the corporation assets sync', [
                'corporationId' => $corporationId,
                'exception' => $e,
            ]);
        }
    }

    /**
     * Sync corporation assets for a given corporation ID.
     * Automatically finds a character with the required access.
     */
    public function syncCorporationAssetsForCorp(int $corporationId): bool
    {
        $character = $this->getCorpAssetsCharacter($corporationId);

        if ($character === null) {
            $this->logger->info('No character with corporation assets access found', [
                'corporationId' => $corporationId,
            ]);
            return false;
        }

        $this->logger->info('Syncing corporation assets using character', [
            'corporationId' => $corporationId,
            'characterName' => $character->getName(),
        ]);

        try {
            $this->syncCorporationAssets($character);
            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Failed to sync corporation assets', [
                'corporationId' => $corporationId,
                'characterName' => $character->getName(),
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function shouldSync(Character $character): bool
    {
        $lastSync = $character->getLastSyncAt();

        if ($lastSync === null) {
            return true;
        }

        $threshold = new \DateTimeImmutable('-' . self::SYNC_INTERVAL_MINUTES . ' minutes');

        return $lastSync < $threshold;
    }

    public function canSync(Character $character): bool
    {
        // Check if character has a valid token
        $token = $character->getEveToken();

        if ($token === null) {
            return false;
        }

        return $character->isAuthValid();
    }

    /**
     * Check if corporation assets can be synced for the given corporation.
     * Returns true if a character with the required scope is available (preferring the Director who configured visibility).
     */
    public function canSyncCorporationAssets(int $corporationId): bool
    {
        return $this->getCorpAssetsCharacter($corporationId) !== null;
    }

    /**
     * Get the character that will be used to sync corporation assets.
     * Prefers the Director who configured visibility, falls back to any character with the scope.
     */
    public function getCorpAssetsCharacter(int $corporationId): ?Character
    {
        return $this->corporationRoleReader->findHolder(
            $corporationId,
            array_values($this->characterRepository->findByCorporationId($corporationId)),
            [],
            [EveConstants::CORPORATION_ASSETS_SCOPE, EveConstants::CORPORATION_ROLES_SCOPE],
        )->holder;
    }

    /**
     * @param array<int, AssetDto> $assetsByItemId
     */
    private function resolveDivisionNumber(AssetDto $assetDto, array $assetsByItemId): ?int
    {
        $visitedItemIds = [];
        $current = $assetDto;
        while (!isset($visitedItemIds[$current->itemId])) {
            if ($current->locationFlag !== null) {
                $divisionNumber = $this->extractDivisionNumber($current->locationFlag);
                if ($divisionNumber !== null) {
                    return $divisionNumber;
                }
            }

            if (!isset($assetsByItemId[$current->locationId])) {
                return null;
            }

            $visitedItemIds[$current->itemId] = true;
            $current = $assetsByItemId[$current->locationId];
        }

        return null;
    }

    private function extractDivisionNumber(string $locationFlag): ?int
    {
        // Location flags for corp hangars: CorpSAG1, CorpSAG2, etc.
        if (preg_match('/^CorpSAG(\d+)$/', $locationFlag, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }
}
