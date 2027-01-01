<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Entity\AssetSyncChange;
use App\Entity\CachedAsset;
use App\Entity\CorpAssetVisibility;
use App\Entity\CorporationMiningExtraction;
use App\Entity\CorporationMiningSyncState;
use App\Entity\CorporationStructure;
use App\Entity\CorporationWalletDonation;
use App\Entity\MoonObserverRecord;
use App\Entity\MoonTaxRefinerySetting;
use App\Entity\MoonTaxStatement;
use App\Entity\MoonTaxSyncState;
use App\Entity\OwnedBlueprint;
use App\Service\Demo\DemoCast;
use Doctrine\ORM\EntityManagerInterface;

class OrphanedCorporationDataPurger
{
    private const array CORPORATION_ENTITIES = [
        CorpAssetVisibility::class,
        CorporationMiningExtraction::class,
        CorporationMiningSyncState::class,
        CorporationStructure::class,
        CorporationWalletDonation::class,
        MoonObserverRecord::class,
        MoonTaxRefinerySetting::class,
        MoonTaxStatement::class,
        MoonTaxSyncState::class,
    ];

    private const array CORPORATION_OWNED_ROW_ENTITIES = [
        AssetSyncChange::class,
        CachedAsset::class,
        OwnedBlueprint::class,
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param list<int> $corporationIdsWithActiveCharacter
     *
     * @return array<string, int> rows of each entity that belong to a corporation without any active character
     */
    public function purge(array $corporationIdsWithActiveCharacter, bool $dryRun): array
    {
        $keptCorporationIds = [...$corporationIdsWithActiveCharacter, DemoCast::CORPORATION_ID];

        if ($dryRun) {
            return $this->rowsByEntity(
                fn (string $entityClass, string $where): int => (int) $this->entityManager
                    ->createQuery(sprintf('SELECT COUNT(e) FROM %s e WHERE %s', $entityClass, $where))
                    ->setParameter('keptCorporationIds', $keptCorporationIds)
                    ->getSingleScalarResult(),
            );
        }

        return $this->entityManager->wrapInTransaction(fn (): array => $this->rowsByEntity(
            fn (string $entityClass, string $where): int => (int) $this->entityManager
                ->createQuery(sprintf('DELETE FROM %s e WHERE %s', $entityClass, $where))
                ->setParameter('keptCorporationIds', $keptCorporationIds)
                ->execute(),
        ));
    }

    /**
     * @param callable(string, string): int $applyTo
     *
     * @return array<string, int>
     */
    private function rowsByEntity(callable $applyTo): array
    {
        $rows = [];
        foreach (self::CORPORATION_ENTITIES as $entityClass) {
            $rows[$entityClass] = $applyTo($entityClass, 'e.corporationId NOT IN (:keptCorporationIds)');
        }
        foreach (self::CORPORATION_OWNED_ROW_ENTITIES as $entityClass) {
            $rows[$entityClass] = $applyTo($entityClass, 'e.character IS NULL AND e.corporationId IS NOT NULL AND e.corporationId NOT IN (:keptCorporationIds)');
        }

        return $rows;
    }
}
