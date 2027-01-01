<?php

declare(strict_types=1);

namespace App\Service\StructureTimer;

use App\Entity\StructureTimer;
use App\Enum\StructureTimerSource;
use App\Repository\StructureTimerRepository;
use App\Service\Mercure\MercurePublisherService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

class StructureTimerRecorder
{
    public const int DUPLICATE_TOLERANCE_SECONDS = 600;

    public function __construct(
        private readonly StructureTimerRepository $timerRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly MercurePublisherService $mercurePublisher,
        private readonly ClockInterface $clock,
    ) {
    }

    public function recordReinforcement(ReinforcementTimer $reinforcement): bool
    {
        $now = $this->clock->now();
        if ($reinforcement->exitAt <= $now) {
            return false;
        }

        $existing = $this->timerRepository->findNearby(
            $reinforcement->corporationId,
            $reinforcement->kind,
            $reinforcement->structureId,
            $reinforcement->structureTypeId,
            $reinforcement->solarSystemId,
            $reinforcement->exitAt,
            self::DUPLICATE_TOLERANCE_SECONDS,
        );
        if ($existing !== null) {
            return false;
        }

        $this->entityManager->persist(new StructureTimer(
            corporationId: $reinforcement->corporationId,
            kind: $reinforcement->kind,
            source: StructureTimerSource::Notification,
            exitAt: $reinforcement->exitAt,
            createdAt: $now,
            structureId: $reinforcement->structureId,
            structureTypeId: $reinforcement->structureTypeId,
            solarSystemId: $reinforcement->solarSystemId,
            notificationId: $reinforcement->notificationId,
        ));
        $this->entityManager->flush();
        $this->mercurePublisher->publishStructureTimersChanged($reinforcement->corporationId);

        return true;
    }
}
