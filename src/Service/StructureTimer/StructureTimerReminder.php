<?php

declare(strict_types=1);

namespace App\Service\StructureTimer;

use App\Entity\Notification;
use App\Entity\StructureTimer;
use App\Entity\User;
use App\Repository\CharacterRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\StructureTimerRepository;
use App\Service\Notification\NotificationDispatcher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

class StructureTimerReminder
{
    public const int LEAD_SECONDS = 3600;
    public const string EXITED_RETENTION = '-1 day';
    private const string NOTIFICATION_ROUTE = '/mining/structures';
    private const string NOTIFICATION_TITLE = 'Structure timer ending soon';

    public function __construct(
        private readonly StructureTimerRepository $timerRepository,
        private readonly CharacterRepository $characterRepository,
        private readonly NotificationDispatcher $dispatcher,
        private readonly InvTypeRepository $typeRepository,
        private readonly MapSolarSystemRepository $solarSystemRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    public function sendDue(): int
    {
        $now = $this->clock->now();
        $sent = 0;

        foreach ($this->timerRepository->findDueForReminder($now, self::LEAD_SECONDS) as $timer) {
            foreach ($this->membersOfCorporation($timer->getCorporationId()) as $member) {
                $this->dispatcher->dispatch(
                    $member,
                    Notification::CATEGORY_STRUCTURE_ALERT,
                    'warning',
                    self::NOTIFICATION_TITLE,
                    $this->describe($timer),
                    [
                        'timerId' => $timer->getId()?->toRfc4122(),
                        'corporationId' => $timer->getCorporationId(),
                        'kind' => $timer->getKind()->value,
                        'exitAt' => $timer->getExitAt()->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
                    ],
                    self::NOTIFICATION_ROUTE,
                );
            }
            $timer->markReminderSent($now);
            $this->entityManager->flush();
            ++$sent;
        }

        return $sent;
    }

    public function purgeExited(): int
    {
        return $this->timerRepository->deleteExitedBefore($this->clock->now()->modify(self::EXITED_RETENTION));
    }

    /**
     * @return list<User>
     */
    private function membersOfCorporation(int $corporationId): array
    {
        $usersByObjectId = [];
        foreach ($this->characterRepository->findByCorporationId($corporationId) as $character) {
            $user = $character->getUser();
            if ($user !== null) {
                $usersByObjectId[spl_object_id($user)] = $user;
            }
        }

        return array_values($usersByObjectId);
    }

    private function describe(StructureTimer $timer): string
    {
        return \sprintf(
            '%s in %s: %s reinforcement ends at %s UTC',
            $this->structureLabel($timer),
            $this->solarSystemName($timer->getSolarSystemId()),
            $timer->getKind()->value,
            $timer->getExitAt()->setTimezone(new \DateTimeZone('UTC'))->format('H:i'),
        );
    }

    private function structureLabel(StructureTimer $timer): string
    {
        $name = $timer->getStructureName();
        if ($name !== null) {
            return $name;
        }

        $typeId = $timer->getStructureTypeId();
        if ($typeId === null) {
            return 'Unknown structure type';
        }

        return $this->typeRepository->findByTypeId($typeId)?->getTypeName() ?? 'Structure type #' . $typeId;
    }

    private function solarSystemName(?int $solarSystemId): string
    {
        if ($solarSystemId === null) {
            return 'unknown system';
        }

        return $this->solarSystemRepository->findBySolarSystemId($solarSystemId)?->getSolarSystemName() ?? 'System #' . $solarSystemId;
    }
}
