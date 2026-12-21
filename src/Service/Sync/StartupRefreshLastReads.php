<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Entity\CachedIndustryJob;
use App\Entity\CharacterWalletReading;
use App\Entity\MiningEntry;
use App\Entity\OwnedBlueprint;
use App\Entity\PlanetaryColony;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

class StartupRefreshLastReads
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function ofIndustryJobs(User $user): ?\DateTimeImmutable
    {
        return $this->latestOfCharactersOf($user, CachedIndustryJob::class, 'job', 'cachedAt');
    }

    public function ofBlueprints(User $user): ?\DateTimeImmutable
    {
        return $this->latestOfCharactersOf($user, OwnedBlueprint::class, 'blueprint', 'syncedAt');
    }

    public function ofBlueprintsOfCorporation(int $corporationId): ?\DateTimeImmutable
    {
        return $this->latestOf(
            $this->entityManager->createQueryBuilder()
                ->select('MAX(blueprint.syncedAt)')
                ->from(OwnedBlueprint::class, 'blueprint')
                ->where('blueprint.corporationId = :corporationId')
                ->setParameter('corporationId', $corporationId),
        );
    }

    public function ofPlanetaryColonies(User $user): ?\DateTimeImmutable
    {
        return $this->latestOfCharactersOf($user, PlanetaryColony::class, 'colony', 'cachedAt');
    }

    public function ofWalletTransactions(User $user): ?\DateTimeImmutable
    {
        return $this->latestOfCharactersOf($user, CharacterWalletReading::class, 'reading', 'readAt');
    }

    public function ofMining(User $user): ?\DateTimeImmutable
    {
        return $this->latestOf(
            $this->entityManager->createQueryBuilder()
                ->select('MAX(entry.syncedAt)')
                ->from(MiningEntry::class, 'entry')
                ->where('entry.user = :user')
                ->setParameter('user', $user),
        );
    }

    /** @param class-string $entityClass */
    private function latestOfCharactersOf(User $user, string $entityClass, string $alias, string $field): ?\DateTimeImmutable
    {
        $characters = $user->getCharacters()->toArray();
        if ($characters === []) {
            return null;
        }

        return $this->latestOf(
            $this->entityManager->createQueryBuilder()
                ->select(sprintf('MAX(%s.%s)', $alias, $field))
                ->from($entityClass, $alias)
                ->where(sprintf('%s.character IN (:characters)', $alias))
                ->setParameter('characters', $characters),
        );
    }

    private function latestOf(QueryBuilder $maximumQuery): ?\DateTimeImmutable
    {
        $latest = $maximumQuery->getQuery()->getSingleScalarResult();

        return $latest === null ? null : new \DateTimeImmutable((string) $latest);
    }
}
