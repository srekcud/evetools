<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CachedCharacterOrder;
use App\Entity\Character;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CachedCharacterOrder>
 */
class CachedCharacterOrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CachedCharacterOrder::class);
    }

    /**
     * @return list<CachedCharacterOrder>
     */
    public function findByCharacter(Character $character): array
    {
        return $this->findBy(['character' => $character]);
    }

    /**
     * @param list<Character> $characters
     * @param list<int>       $typeIds
     *
     * @return list<CachedCharacterOrder>
     */
    public function findByCharactersAndTypes(array $characters, array $typeIds): array
    {
        if ($characters === [] || $typeIds === []) {
            return [];
        }

        return array_values($this->createQueryBuilder('o')
            ->where('o.character IN (:characters)')
            ->andWhere('o.typeId IN (:typeIds)')
            ->setParameter('characters', $characters)
            ->setParameter('typeIds', $typeIds)
            ->orderBy('o.orderId', 'ASC')
            ->getQuery()
            ->getResult());
    }

    public function sumRemainingValueByUser(User $user): float
    {
        $sum = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COALESCE(SUM(o.price * o.volume_remain), 0) FROM cached_character_orders o JOIN characters c ON c.id = o.character_id WHERE c.user_id = :userId',
            ['userId' => $user->getId()],
        );

        return (float) $sum;
    }
}
