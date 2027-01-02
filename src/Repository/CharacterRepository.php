<?php

declare(strict_types=1);

namespace App\Repository;

use App\Constant\EveConstants;
use App\Entity\Character;
use App\Entity\User;
use App\Enum\AuthStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Character>
 */
class CharacterRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Character::class);
    }

    public function save(Character $character, bool $flush = false): void
    {
        $this->getEntityManager()->persist($character);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Character $character, bool $flush = false): void
    {
        $this->getEntityManager()->remove($character);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByEveCharacterId(int $eveCharacterId): ?Character
    {
        return $this->findOneBy(['eveCharacterId' => $eveCharacterId]);
    }

    /**
     * @return Character[]
     */
    public function findByUser(User $user): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.user = :user')
            ->setParameter('user', $user)
            ->leftJoin('c.eveToken', 't')
            ->addSelect('t')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Character[]
     */
    public function findByCorporationId(int $corporationId): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.corporationId = :corporationId')
            ->setParameter('corporationId', $corporationId)
            ->leftJoin('c.eveToken', 't')
            ->addSelect('t')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<int> $corporationIds
     *
     * @return list<Character>
     */
    public function findSharingSkillsInCorporations(array $corporationIds): array
    {
        if ([] === $corporationIds) {
            return [];
        }

        return $this->createQueryBuilder('c')
            ->innerJoin('c.user', 'u')
            ->where('u.shareSkillsWithCorporation = true')
            ->andWhere('c.corporationId IN (:corporationIds)')
            ->andWhere('c.authStatus = :valid')
            ->setParameter('corporationIds', $corporationIds)
            ->setParameter('valid', AuthStatus::Valid)
            ->orderBy('c.name', 'ASC')
            ->addOrderBy('c.eveCharacterId', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Character[]
     */
    public function findWithValidTokens(): array
    {
        return $this->createQueryBuilder('c')
            ->join('c.eveToken', 't')
            ->join('c.user', 'u')
            ->where('c.authStatus = :validStatus')
            ->setParameter('validStatus', AuthStatus::Valid)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Character[]
     */
    public function findAllWithToken(): array
    {
        return $this->createQueryBuilder('c')
            ->addSelect('t', 'u')
            ->join('c.eveToken', 't')
            ->leftJoin('c.user', 'u')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Character[]
     */
    public function findActiveWithValidTokens(int $activeDays = 7): array
    {
        $threshold = new \DateTimeImmutable("-{$activeDays} days");

        return $this->createQueryBuilder('c')
            ->join('c.eveToken', 't')
            ->join('c.user', 'u')
            ->where('c.authStatus = :validStatus')
            ->andWhere('u.lastLoginAt >= :threshold')
            ->setParameter('validStatus', AuthStatus::Valid)
            ->setParameter('threshold', $threshold)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<int>
     */
    public function findCorporationIdsWithActiveCharacter(\DateTimeImmutable $threshold): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('DISTINCT c.corporationId AS corporationId')
            ->join('c.eveToken', 't')
            ->join('c.user', 'u')
            ->where('c.authStatus = :validStatus')
            ->andWhere('u.lastLoginAt >= :threshold OR (u.lastLoginAt IS NULL AND u.createdAt >= :threshold)')
            ->setParameter('validStatus', AuthStatus::Valid)
            ->setParameter('threshold', $threshold)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(intval(...), $rows));
    }

    /**
     * The character whose token syncs a structure market: it belongs to a user who requested the structure
     * (preferred or listed market structure, or no market structure at all for the default structure) and carries the
     * structure market scope. The most recently logged-in user wins.
     */
    public function findStructureMarketRequester(int $structureId, bool $isDefaultStructure): ?Character
    {
        /** @var Character[] $candidates */
        $candidates = $this->createQueryBuilder('c')
            ->join('c.eveToken', 't')
            ->join('c.user', 'u')
            ->addSelect('CASE WHEN u.lastLoginAt IS NULL THEN 1 ELSE 0 END AS HIDDEN neverLoggedIn')
            ->where('c.authStatus = :validStatus')
            ->setParameter('validStatus', AuthStatus::Valid)
            ->orderBy('neverLoggedIn', 'ASC')
            ->addOrderBy('u.lastLoginAt', 'DESC')
            ->getQuery()
            ->getResult();

        foreach ($candidates as $character) {
            $user = $character->getUser();
            if (null === $user) {
                continue;
            }
            $requestsStructure = $user->followsMarketStructure($structureId)
                || ($isDefaultStructure && null === $user->getEffectiveMarketStructureId());
            if ($requestsStructure && $character->getEveToken()?->hasScope(EveConstants::STRUCTURE_MARKET_SCOPE) === true) {
                return $character;
            }
        }

        return null;
    }

    /**
     * Find a character that can access corporation assets for a given corporation.
     * The character must have a valid token with the esi-assets.read_corporation_assets.v1 scope.
     */
    public function findWithCorpAssetsAccess(int $corporationId): ?Character
    {
        return $this->findWithCorpScope($corporationId, 'esi-assets.read_corporation_assets.v1');
    }

    public function findWithCorpBlueprintsAccess(int $corporationId): ?Character
    {
        return $this->findWithCorpScope($corporationId, EveConstants::CORPORATION_BLUEPRINTS_SCOPE);
    }

    /**
     * Find a character in a corporation with a specific scope.
     */
    private function findWithCorpScope(int $corporationId, string $scope): ?Character
    {
        $characters = $this->createQueryBuilder('c')
            ->join('c.eveToken', 't')
            ->join('c.user', 'u')
            ->where('c.corporationId = :corporationId')
            ->andWhere('c.authStatus = :validStatus')
            ->setParameter('corporationId', $corporationId)
            ->setParameter('validStatus', AuthStatus::Valid)
            ->getQuery()
            ->getResult();

        foreach ($characters as $character) {
            $token = $character->getEveToken();
            if ($token !== null && $token->hasScope($scope)) {
                return $character;
            }
        }

        return null;
    }
}
