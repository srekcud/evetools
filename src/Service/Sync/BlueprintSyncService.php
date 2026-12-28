<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Constant\EveConstants;
use App\Dto\BlueprintDto;
use App\Entity\Character;
use App\Entity\OwnedBlueprint;
use App\Entity\User;
use App\Enum\CharacterSyncFailureReason;
use App\Enum\CorporationRoleStatus;
use App\Repository\CachedAssetRepository;
use App\Repository\CharacterRepository;
use App\Repository\OwnedBlueprintRepository;
use App\Service\ESI\BlueprintsService;
use App\Service\ESI\CorporationRoleLookup;
use App\Service\ESI\CorporationRoleReader;
use Doctrine\ORM\EntityManagerInterface;

class BlueprintSyncService
{
    private const string SYNC_TYPE = 'blueprints';

    private const string DIVISION_FLAG_PATTERN = '/^CorpSAG([1-7])$/';

    public function __construct(
        private readonly BlueprintsService $blueprintsService,
        private readonly OwnedBlueprintRepository $ownedBlueprintRepository,
        private readonly CachedAssetRepository $cachedAssetRepository,
        private readonly CharacterRepository $characterRepository,
        private readonly CorporationRoleReader $corporationRoleReader,
        private readonly EntityManagerInterface $entityManager,
        private readonly SyncRunFactory $syncRuns,
    ) {
    }

    /** @param list<int>|null $corporationIdsToRead */
    public function syncUserBlueprints(User $user, ?array $corporationIdsToRead = null): void
    {
        $userId = $user->getId()?->toRfc4122() ?? throw new \LogicException('Cannot sync blueprints of a user without id');

        $run = $this->syncRuns->startForUser($userId, self::SYNC_TYPE, 'Fetching blueprints...');

        $run->guard(function () use ($user, $corporationIdsToRead, $run): void {
            $characters = $user->getCharacters()->getValues();
            $userCorporationIds = $user->getCharacterCorporationIds();
            $corporationIds = $corporationIdsToRead === null
                ? $userCorporationIds
                : array_values(array_intersect($userCorporationIds, $corporationIdsToRead));
            $stepCount = count($characters) + count($corporationIds);
            $stepsDone = 0;
            $corporationNames = [];
            foreach ($characters as $character) {
                $corporationNames[$character->getCorporationId()] = $character->getCorporationName();
            }
            $syncedCharacters = 0;
            $syncedCorporations = 0;
            $failures = [];

            foreach ($characters as $character) {
                $outcome = $this->syncCharacter($character, $run);
                if ($outcome instanceof CharacterSyncFailure) {
                    $failures[] = $outcome->toArray();
                } elseif ($outcome) {
                    $syncedCharacters++;
                }

                $this->publishProgress($run, ++$stepsDone, $stepCount);
            }

            foreach ($corporationIds as $corporationId) {
                $outcome = $this->syncCorporation($corporationId, $corporationNames[$corporationId], $run);
                if ($outcome instanceof CharacterSyncFailure) {
                    $failures[] = $outcome->toArray();
                } elseif ($outcome) {
                    $syncedCorporations++;
                }

                $this->publishProgress($run, ++$stepsDone, $stepCount);
            }

            $data = [
                'characters' => $syncedCharacters,
                'corporations' => $syncedCorporations,
                'failedCharacters' => $failures,
            ];

            if ($failures !== [] && $syncedCharacters === 0 && $syncedCorporations === 0) {
                $run->fail('No blueprints could be synced', $data);

                return;
            }

            $corporationsWithoutDirector = count(array_filter($failures, static fn (array $failure): bool => $failure['reason'] === CharacterSyncFailureReason::NoDirector->value));
            $charactersNotSynced = count($failures) - $corporationsWithoutDirector;

            $message = sprintf('%d characters and %d corporations synced', $syncedCharacters, $syncedCorporations);
            if ($charactersNotSynced > 0) {
                $message .= sprintf(', %d characters not synced', $charactersNotSynced);
            }
            if ($corporationsWithoutDirector > 0) {
                $message .= sprintf(', %d corporations without a Director', $corporationsWithoutDirector);
            }
            $run->complete($message, $data);
        });
    }

    private function publishProgress(SyncRun $run, int $stepsDone, int $stepCount): void
    {
        $run->progress(
            intdiv(100 * $stepsDone, $stepCount),
            sprintf('%d/%d steps processed', $stepsDone, $stepCount),
        );
    }

    private function syncCharacter(Character $character, SyncRun $run): bool|CharacterSyncFailure
    {
        $token = $character->getEveToken();
        if ($token === null || !$character->isAuthValid() || !$token->hasScope(EveConstants::CHARACTER_BLUEPRINTS_SCOPE)) {
            return false;
        }

        $blueprints = $run->isolateCharacter(
            $character,
            'Failed to read character blueprints',
            fn (): array => $this->blueprintsService->getCharacterBlueprints($character),
        );
        if ($blueprints instanceof CharacterSyncFailure) {
            return $blueprints;
        }

        $this->ownedBlueprintRepository->deleteByCharacter($character);
        $syncedAt = new \DateTimeImmutable();
        foreach ($blueprints as $blueprint) {
            $this->entityManager->persist(
                $this->ownedBlueprintOf($blueprint, $syncedAt)->setCharacter($character),
            );
        }
        $this->entityManager->flush();

        return true;
    }

    private function syncCorporation(int $corporationId, string $corporationName, SyncRun $run): bool|CharacterSyncFailure
    {
        $lookup = $this->corporationReaderLookup($corporationId);
        $reader = $lookup->holder;
        if ($reader === null) {
            return $lookup->status === CorporationRoleStatus::RoleAbsent
                ? CharacterSyncFailure::noDirector($corporationId, $corporationName)
                : false;
        }

        $blueprints = $run->isolateCharacter(
            $reader,
            'Failed to read corporation blueprints',
            fn (): array => $this->blueprintsService->getCorporationBlueprints($reader),
        );
        if ($blueprints instanceof CharacterSyncFailure) {
            return $blueprints;
        }

        $this->ownedBlueprintRepository->deleteByCorporationId($corporationId);
        $syncedAt = new \DateTimeImmutable();
        foreach ($blueprints as $blueprint) {
            $this->entityManager->persist(
                $this->ownedBlueprintOf($blueprint, $syncedAt)
                    ->setCorporationId($corporationId)
                    ->setDivisionNumber($this->divisionOf($blueprint, $corporationId)),
            );
        }
        $this->entityManager->flush();

        return true;
    }

    private function corporationReaderLookup(int $corporationId): CorporationRoleLookup
    {
        return $this->corporationRoleReader->findHolder(
            $corporationId,
            array_values($this->characterRepository->findByCorporationId($corporationId)),
            [],
            [EveConstants::CORPORATION_BLUEPRINTS_SCOPE, EveConstants::CORPORATION_ROLES_SCOPE],
        );
    }

    private function ownedBlueprintOf(BlueprintDto $blueprint, \DateTimeImmutable $syncedAt): OwnedBlueprint
    {
        return (new OwnedBlueprint())
            ->setItemId($blueprint->itemId)
            ->setTypeId($blueprint->typeId)
            ->setLocationId($blueprint->locationId)
            ->setLocationFlag($blueprint->locationFlag)
            ->setQuantity($blueprint->quantity)
            ->setMaterialEfficiency($blueprint->materialEfficiency)
            ->setTimeEfficiency($blueprint->timeEfficiency)
            ->setRuns($blueprint->runs)
            ->setSyncedAt($syncedAt);
    }

    private function divisionOf(BlueprintDto $blueprint, int $corporationId): ?int
    {
        $divisionNumber = self::divisionNumberOfFlag($blueprint->locationFlag);
        if ($divisionNumber !== null) {
            return $divisionNumber;
        }

        $container = $this->cachedAssetRepository->findOneBy([
            'itemId' => $blueprint->locationId,
            'corporationId' => $corporationId,
        ]);
        $containerFlag = $container?->getLocationFlag();

        return $containerFlag === null ? null : self::divisionNumberOfFlag($containerFlag);
    }

    private static function divisionNumberOfFlag(string $locationFlag): ?int
    {
        return preg_match(self::DIVISION_FLAG_PATTERN, $locationFlag, $matches) === 1 ? (int) $matches[1] : null;
    }
}
