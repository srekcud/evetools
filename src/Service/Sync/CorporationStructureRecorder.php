<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Entity\CorporationStructure;
use App\Repository\CorporationStructureRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

final readonly class CorporationStructureRecorder
{
    public function __construct(
        private CorporationStructureRepository $structureRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<CorporationStructureSnapshot> $snapshots
     */
    public function record(int $corporationId, array $snapshots): void
    {
        $now = $this->clock->now();
        $seenStructureIds = [];

        foreach ($snapshots as $snapshot) {
            $seenStructureIds[$snapshot->structureId] = true;
            $structure = $this->structureRepository->findOneBy(['structureId' => $snapshot->structureId])
                ?? (new CorporationStructure())->setStructureId($snapshot->structureId);

            $structure->setCorporationId($corporationId)
                ->setName($snapshot->name)
                ->setTypeId($snapshot->typeId)
                ->setSystemId($snapshot->systemId)
                ->setState($snapshot->state)
                ->setFuelExpiresAt($snapshot->fuelExpiresAt)
                ->setOfflineServiceNames($snapshot->offlineServiceNames)
                ->setSyncedAt($now);
            $this->entityManager->persist($structure);
        }

        foreach ($this->structureRepository->findBy(['corporationId' => $corporationId]) as $stored) {
            if (!isset($seenStructureIds[$stored->getStructureId()])) {
                $this->entityManager->remove($stored);
            }
        }
    }
}
