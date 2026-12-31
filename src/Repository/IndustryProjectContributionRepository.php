<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectParticipant;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<IndustryProjectContribution>
 */
class IndustryProjectContributionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, IndustryProjectContribution::class);
    }

    /**
     * @return IndustryProjectContribution[]
     */
    public function findApprovedByProject(IndustryProject $project): array
    {
        return $this->createQueryBuilder('c')
            ->addSelect('contributor', 'contributorUser', 'contributorCharacter', 'contributorToken', 'requiredLine')
            ->join('c.member', 'contributor')
            ->leftJoin('c.bomItem', 'requiredLine')
            ->leftJoin('contributor.user', 'contributorUser')
            ->leftJoin('contributorUser.mainCharacter', 'contributorCharacter')
            ->leftJoin('contributorCharacter.eveToken', 'contributorToken')
            ->andWhere('c.project = :project')
            ->andWhere('c.status = :status')
            ->setParameter('project', $project)
            ->setParameter('status', ContributionStatus::Approved->value)
            ->getQuery()
            ->getResult();
    }

    /**
     * Approved contribution value per project, keyed by project UUID (RFC 4122); 0.0 for a project without any.
     *
     * @param list<IndustryProject> $projects
     *
     * @return array<string, float|null>
     */
    public function sumApprovedValueByProject(array $projects): array
    {
        if ($projects === []) {
            return [];
        }

        $values = [];
        foreach ($projects as $project) {
            $values[(string) $project->getId()] = 0.0;
        }

        $uncappedRows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.project) AS projectId', 'SUM(c.estimatedValue) AS approvedValue', 'SUM(CASE WHEN c.estimatedValue IS NULL THEN 1 ELSE 0 END) AS unknownValueCount')
            ->andWhere('c.project IN (:projects)')
            ->andWhere('c.status = :status')
            ->innerJoin('c.project', 'project')
            ->andWhere('(c.type != :material OR c.bomItem IS NULL OR project.lifecycle.surplusStoredAt IS NOT NULL)')
            ->setParameter('projects', $projects)
            ->setParameter('status', ContributionStatus::Approved->value)
            ->setParameter('material', ContributionType::Material->value)
            ->groupBy('c.project')
            ->getQuery()
            ->getScalarResult();

        $cappedRows = $this->createQueryBuilder('c')
            ->select(
                'IDENTITY(c.project) AS projectId',
                'SUM(c.estimatedValue) AS lineValue',
                'SUM(CASE WHEN c.estimatedValue IS NULL THEN 1 ELSE 0 END) AS unknownValueCount',
                'SUM(c.quantity) AS contributedQuantity',
                'line.requiredQuantity AS requiredQuantity',
            )
            ->innerJoin('c.bomItem', 'line')
            ->innerJoin('c.project', 'project')
            ->andWhere('project.lifecycle.surplusStoredAt IS NULL')
            ->andWhere('c.project IN (:projects)')
            ->andWhere('c.status = :status')
            ->andWhere('c.type = :material')
            ->setParameter('projects', $projects)
            ->setParameter('status', ContributionStatus::Approved->value)
            ->setParameter('material', ContributionType::Material->value)
            ->groupBy('c.project', 'line.id', 'line.requiredQuantity')
            ->getQuery()
            ->getScalarResult();

        foreach ($uncappedRows as $row) {
            $values[(string) $row['projectId']] = (int) $row['unknownValueCount'] > 0 ? null : (float) $row['approvedValue'];
        }
        foreach ($cappedRows as $row) {
            $projectId = (string) $row['projectId'];
            if ((int) $row['unknownValueCount'] > 0) {
                $values[$projectId] = null;
                continue;
            }
            if ($values[$projectId] === null) {
                continue;
            }
            $contributedQuantity = (int) $row['contributedQuantity'];
            $requiredQuantity = (int) $row['requiredQuantity'];
            $values[$projectId] += $contributedQuantity > $requiredQuantity
                ? (float) $row['lineValue'] * $requiredQuantity / $contributedQuantity
                : (float) $row['lineValue'];
        }

        return $values;
    }

    /**
     * @param list<IndustryProject> $projects
     *
     * @return array<string, int>
     */
    public function countByProject(array $projects): array
    {
        if ($projects === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.project) AS projectId', 'COUNT(c.id) AS contributionsCount')
            ->andWhere('c.project IN (:projects)')
            ->setParameter('projects', $projects)
            ->groupBy('c.project')
            ->getQuery()
            ->getScalarResult();

        $counts = [];
        foreach ($projects as $project) {
            $counts[(string) $project->getId()] = 0;
        }
        foreach ($rows as $row) {
            $counts[(string) $row['projectId']] = (int) $row['contributionsCount'];
        }

        return $counts;
    }

    /**
     * @return list<string>
     */
    public function findContributedBomItemIds(IndustryProject $project): array
    {
        $bomItemIds = $this->createQueryBuilder('c')
            ->select('DISTINCT IDENTITY(c.bomItem)')
            ->andWhere('c.project = :project')
            ->andWhere('c.bomItem IS NOT NULL')
            ->setParameter('project', $project)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(static fn (mixed $id): string => Uuid::fromString((string) $id)->toRfc4122(), $bomItemIds));
    }

    /**
     * @return list<string>
     */
    public function findBomItemIdsWithMaterialContributionOf(IndustryProject $project, User $user): array
    {
        $bomItemIds = $this->createQueryBuilder('c')
            ->select('DISTINCT IDENTITY(c.bomItem)')
            ->join('c.member', 'm')
            ->andWhere('c.project = :project')
            ->andWhere('m.user = :user')
            ->andWhere('c.bomItem IS NOT NULL')
            ->andWhere('c.type = :type')
            ->andWhere('c.status IN (:statuses)')
            ->setParameter('project', $project)
            ->setParameter('user', $user)
            ->setParameter('type', ContributionType::Material->value)
            ->setParameter('statuses', [ContributionStatus::Pending->value, ContributionStatus::Approved->value])
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(static fn (mixed $id): string => Uuid::fromString((string) $id)->toRfc4122(), $bomItemIds));
    }

    /**
     * @return array<string, array<string, int>> pending quantity by line id then participant id
     */
    public function sumPendingQuantityByLineAndParticipant(IndustryProject $project): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.bomItem) AS lineId', 'IDENTITY(c.member) AS participantId', 'SUM(c.quantity) AS pendingQuantity')
            ->andWhere('c.project = :project')
            ->andWhere('c.bomItem IS NOT NULL')
            ->andWhere('c.status = :status')
            ->groupBy('c.bomItem', 'c.member')
            ->setParameter('project', $project)
            ->setParameter('status', ContributionStatus::Pending->value)
            ->getQuery()
            ->getArrayResult();

        $pendingQuantities = [];
        foreach ($rows as $row) {
            $lineId = Uuid::fromString((string) $row['lineId'])->toRfc4122();
            $participantId = Uuid::fromString((string) $row['participantId'])->toRfc4122();
            $pendingQuantities[$lineId][$participantId] = (int) $row['pendingQuantity'];
        }

        return $pendingQuantities;
    }

    /**
     * @return array<string, int> pending and approved material quantity by line id
     */
    public function sumClaimedMaterialQuantityByLine(IndustryProject $project): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('IDENTITY(c.bomItem) AS lineId', 'SUM(c.quantity) AS claimedQuantity')
            ->andWhere('c.project = :project')
            ->andWhere('c.bomItem IS NOT NULL')
            ->andWhere('c.type = :type')
            ->andWhere('c.status IN (:statuses)')
            ->groupBy('c.bomItem')
            ->setParameter('project', $project)
            ->setParameter('type', ContributionType::Material->value)
            ->setParameter('statuses', [ContributionStatus::Pending->value, ContributionStatus::Approved->value])
            ->getQuery()
            ->getArrayResult();

        $claimedQuantities = [];
        foreach ($rows as $row) {
            $claimedQuantities[Uuid::fromString((string) $row['lineId'])->toRfc4122()] = (int) $row['claimedQuantity'];
        }

        return $claimedQuantities;
    }

    /**
     * @return array<int, int> by typeId
     */
    public function findIntermediateStockByTypeId(IndustryProject $project, ?User $contributor = null): array
    {
        $query = $this->createQueryBuilder('c')
            ->select('line.typeId AS typeId', 'SUM(c.quantity) AS stock')
            ->join('c.bomItem', 'line')
            ->andWhere('c.project = :project')
            ->andWhere('c.type = :type')
            ->andWhere('c.status = :status')
            ->andWhere('line.isJob = true')
            ->andWhere('line.activityType IN (:producingActivities)')
            ->setParameter('project', $project)
            ->setParameter('type', ContributionType::Material->value)
            ->setParameter('status', ContributionStatus::Approved->value)
            ->setParameter('producingActivities', [IndustryProjectBomLine::ACTIVITY_MANUFACTURING, IndustryProjectBomLine::ACTIVITY_REACTION])
            ->groupBy('line.typeId');

        if (null !== $contributor) {
            $query->join('c.member', 'contributorMember')
                ->andWhere('contributorMember.user = :contributor')
                ->setParameter('contributor', $contributor);
        }

        $rows = $query->getQuery()->getScalarResult();

        $stockByTypeId = [];
        foreach ($rows as $row) {
            $stockByTypeId[(int) $row['typeId']] = (int) $row['stock'];
        }

        return $stockByTypeId;
    }

    /**
     * Find an existing contribution for a member on a specific BOM item with a given type and matching statuses.
     *
     * @param ContributionStatus[] $statuses
     */
    public function findByMemberBomItemAndType(
        IndustryProjectParticipant $member,
        IndustryProjectBomLine $bomItem,
        ContributionType $type,
        array $statuses,
    ): ?IndustryProjectContribution {
        if (empty($statuses)) {
            return null;
        }

        return $this->createQueryBuilder('c')
            ->andWhere('c.member = :member')
            ->andWhere('c.bomItem = :bomItem')
            ->andWhere('c.type = :type')
            ->andWhere('c.status IN (:statuses)')
            ->setParameter('member', $member)
            ->setParameter('bomItem', $bomItem)
            ->setParameter('type', $type)
            ->setParameter('statuses', array_map(static fn (ContributionStatus $s) => $s->value, $statuses))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Contributions of a project, most recent first, with the contributing member, its user and main character,
     * the BOM item and the reviewer with its main character fetch-joined.
     *
     * @return IndustryProjectContribution[]
     */
    public function findByProjectForListing(IndustryProject $project): array
    {
        return $this->createQueryBuilder('c')
            ->addSelect('contributor', 'contributorUser', 'contributorCharacter', 'contributorToken', 'bomItem', 'linePurchase', 'reviewer', 'reviewerCharacter', 'reviewerToken')
            ->join('c.member', 'contributor')
            ->join('contributor.user', 'contributorUser')
            // Character::eveToken is an inverse OneToOne: not joined, Doctrine would load it row by row
            ->leftJoin('contributorUser.mainCharacter', 'contributorCharacter')
            ->leftJoin('contributorCharacter.eveToken', 'contributorToken')
            ->leftJoin('c.bomItem', 'bomItem')
            ->leftJoin('bomItem.purchases', 'linePurchase')
            ->leftJoin('c.reviewedBy', 'reviewer')
            ->leftJoin('reviewer.mainCharacter', 'reviewerCharacter')
            ->leftJoin('reviewerCharacter.eveToken', 'reviewerToken')
            ->andWhere('c.project = :project')
            ->setParameter('project', $project)
            ->orderBy('c.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<IndustryProjectContribution>
     */
    public function findPendingRevaluableOf(User $user): array
    {
        return $this->createQueryBuilder('contribution')
            ->innerJoin('contribution.member', 'participant')
            ->innerJoin('contribution.bomItem', 'line')
            ->where('participant.user = :user')
            ->andWhere('contribution.status = :pending')
            ->andWhere('contribution.type = :material')
            ->andWhere('contribution.isAutoDetected = false')
            ->andWhere('line.isJob = false')
            ->andWhere('contribution.awaitingQuantity > 0 OR contribution.valuedAtJitaPrice = true')
            ->setParameter('user', $user)
            ->setParameter('pending', ContributionStatus::Pending->value)
            ->setParameter('material', ContributionType::Material->value)
            ->getQuery()
            ->getResult();
    }
}
