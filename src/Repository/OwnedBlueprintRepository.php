<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Character;
use App\Entity\OwnedBlueprint;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OwnedBlueprint>
 */
class OwnedBlueprintRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OwnedBlueprint::class);
    }

    /**
     * @param list<Character> $characters
     *
     * @return list<OwnedBlueprint>
     */
    public function findByCharacters(array $characters): array
    {
        if ($characters === []) {
            return [];
        }

        return array_values($this->createQueryBuilder('b')
            ->where('b.character IN (:characters)')
            ->setParameter('characters', $characters)
            ->orderBy('b.itemId', 'ASC')
            ->getQuery()
            ->getResult());
    }

    /** @return list<OwnedBlueprint> */
    public function findByCorporationId(int $corporationId): array
    {
        return array_values($this->createQueryBuilder('b')
            ->where('b.corporationId = :corporationId')
            ->setParameter('corporationId', $corporationId)
            ->orderBy('b.itemId', 'ASC')
            ->getQuery()
            ->getResult());
    }

    /**
     * @param list<Character> $characters
     *
     * @return list<array{itemId: int, typeId: int, locationId: int, quantity: int, materialEfficiency: int, timeEfficiency: int, runs: int, divisionNumber: null, ownerName: string}>
     */
    public function findLibraryLinesByCharacters(array $characters): array
    {
        if ($characters === []) {
            return [];
        }

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT b.item_id, b.type_id, b.location_id, b.quantity, b.material_efficiency, b.time_efficiency, b.runs, c.name AS owner_name
            FROM owned_blueprints b
            JOIN characters c ON c.id = b.character_id
            WHERE b.character_id IN (:characterIds)
            ORDER BY b.item_id ASC',
            ['characterIds' => $this->idsOf($characters)],
            ['characterIds' => ArrayParameterType::STRING],
        );

        return array_map(static fn (array $row): array => [
            'itemId' => (int) $row['item_id'],
            'typeId' => (int) $row['type_id'],
            'locationId' => (int) $row['location_id'],
            'quantity' => (int) $row['quantity'],
            'materialEfficiency' => (int) $row['material_efficiency'],
            'timeEfficiency' => (int) $row['time_efficiency'],
            'runs' => (int) $row['runs'],
            'divisionNumber' => null,
            'ownerName' => (string) $row['owner_name'],
        ], $rows);
    }

    /**
     * @return list<array{itemId: int, typeId: int, locationId: int, quantity: int, materialEfficiency: int, timeEfficiency: int, runs: int, divisionNumber: int|null, ownerName: null}>
     */
    public function findLibraryLinesByCorporationId(int $corporationId): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT b.item_id, b.type_id, b.location_id, b.quantity, b.material_efficiency, b.time_efficiency, b.runs, b.division_number
            FROM owned_blueprints b
            WHERE b.corporation_id = :corporationId
            ORDER BY b.item_id ASC',
            ['corporationId' => $corporationId],
        );

        return array_map(static fn (array $row): array => [
            'itemId' => (int) $row['item_id'],
            'typeId' => (int) $row['type_id'],
            'locationId' => (int) $row['location_id'],
            'quantity' => (int) $row['quantity'],
            'materialEfficiency' => (int) $row['material_efficiency'],
            'timeEfficiency' => (int) $row['time_efficiency'],
            'runs' => (int) $row['runs'],
            'divisionNumber' => null === $row['division_number'] ? null : (int) $row['division_number'],
            'ownerName' => null,
        ], $rows);
    }

    /**
     * @param list<Character> $characters
     *
     * @return list<array{typeId: int, materialEfficiency: int, timeEfficiency: int, original: bool, researcherEveCharacterId: int}> one per blueprint type
     */
    public function findBestUsesByCharacters(array $characters): array
    {
        if ($characters === []) {
            return [];
        }

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT DISTINCT ON (b.type_id) b.type_id, b.material_efficiency, b.time_efficiency, (CASE WHEN b.quantity <> :copyQuantity THEN 1 ELSE 0 END) AS original, c.eve_character_id
            FROM owned_blueprints b
            JOIN characters c ON c.id = b.character_id
            WHERE b.character_id IN (:characterIds)
            ORDER BY b.type_id, b.material_efficiency DESC, b.time_efficiency DESC, original DESC, b.item_id ASC',
            ['copyQuantity' => OwnedBlueprint::COPY_QUANTITY, 'characterIds' => $this->idsOf($characters)],
            ['characterIds' => ArrayParameterType::STRING],
        );

        return array_map(static fn (array $row): array => [
            'typeId' => (int) $row['type_id'],
            'materialEfficiency' => (int) $row['material_efficiency'],
            'timeEfficiency' => (int) $row['time_efficiency'],
            'original' => 1 === (int) $row['original'],
            'researcherEveCharacterId' => (int) $row['eve_character_id'],
        ], $rows);
    }

    /**
     * @return list<array{typeId: int, divisionNumber: int|null, materialEfficiency: int, timeEfficiency: int, original: bool}> one per blueprint type and division
     */
    public function findBestUsesByCorporationId(int $corporationId): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT DISTINCT ON (b.type_id, b.division_number) b.type_id, b.division_number, b.material_efficiency, b.time_efficiency, (CASE WHEN b.quantity <> :copyQuantity THEN 1 ELSE 0 END) AS original
            FROM owned_blueprints b
            WHERE b.corporation_id = :corporationId
            ORDER BY b.type_id, b.division_number, b.material_efficiency DESC, b.time_efficiency DESC, original DESC, b.item_id ASC',
            ['copyQuantity' => OwnedBlueprint::COPY_QUANTITY, 'corporationId' => $corporationId],
        );

        return array_map(static fn (array $row): array => [
            'typeId' => (int) $row['type_id'],
            'divisionNumber' => null === $row['division_number'] ? null : (int) $row['division_number'],
            'materialEfficiency' => (int) $row['material_efficiency'],
            'timeEfficiency' => (int) $row['time_efficiency'],
            'original' => 1 === (int) $row['original'],
        ], $rows);
    }

    /**
     * @param list<Character> $characters
     *
     * @return list<int>
     */
    public function findOriginalTypeIdsByCharacters(array $characters): array
    {
        if ($characters === []) {
            return [];
        }

        return array_map('intval', $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT b.type_id FROM owned_blueprints b WHERE b.character_id IN (:characterIds) AND b.quantity <> :copyQuantity ORDER BY b.type_id',
            ['copyQuantity' => OwnedBlueprint::COPY_QUANTITY, 'characterIds' => $this->idsOf($characters)],
            ['characterIds' => ArrayParameterType::STRING],
        ));
    }

    /**
     * @return list<array{typeId: int, divisionNumber: int|null}> one per blueprint type and division holding an original
     */
    public function findOriginalTypeIdsByCorporationId(int $corporationId): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT DISTINCT b.type_id, b.division_number FROM owned_blueprints b WHERE b.corporation_id = :corporationId AND b.quantity <> :copyQuantity ORDER BY b.type_id, b.division_number',
            ['copyQuantity' => OwnedBlueprint::COPY_QUANTITY, 'corporationId' => $corporationId],
        );

        return array_map(static fn (array $row): array => [
            'typeId' => (int) $row['type_id'],
            'divisionNumber' => null === $row['division_number'] ? null : (int) $row['division_number'],
        ], $rows);
    }

    /**
     * @param list<Character> $characters
     *
     * @return list<string>
     */
    private function idsOf(array $characters): array
    {
        return array_map(
            static fn (Character $character): string => ($character->getId() ?? throw new \LogicException('A character holding blueprints must be persisted.'))->toRfc4122(),
            $characters,
        );
    }

    public function deleteByCharacter(Character $character): int
    {
        return (int) $this->createQueryBuilder('b')
            ->delete()
            ->where('b.character = :character')
            ->setParameter('character', $character)
            ->getQuery()
            ->execute();
    }

    public function deleteByCorporationId(int $corporationId): int
    {
        return (int) $this->createQueryBuilder('b')
            ->delete()
            ->where('b.corporationId = :corporationId')
            ->setParameter('corporationId', $corporationId)
            ->getQuery()
            ->execute();
    }
}
