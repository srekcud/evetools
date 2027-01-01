<?php

declare(strict_types=1);

namespace App\Service\CorporationStructure;

use App\Entity\CorporationStructure;
use App\Entity\Notification;
use App\Entity\StructureFuelAlert;
use App\Entity\User;
use App\Enum\StructureFuelStage;
use App\Industry\Application\StructureHealthAssessor;
use App\Repository\CharacterRepository;
use App\Repository\CorporationStructureRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\StructureFuelAlertRepository;
use App\Repository\UserNotificationPreferenceRepository;
use App\Service\Notification\NotificationDispatcher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

final readonly class StructureFuelAlertSender
{
    private const string STRUCTURES_ROUTE = '/mining/structures';
    private const string EVE_CLOCK_FORMAT = 'H:i';
    private const int SECONDS_PER_DAY = 86_400;
    private const int REFUEL_TOLERANCE_SECONDS = 3_600;

    public function __construct(
        private CorporationStructureRepository $structureRepository,
        private StructureFuelAlertRepository $alertRepository,
        private CharacterRepository $characterRepository,
        private UserNotificationPreferenceRepository $preferenceRepository,
        private MapSolarSystemRepository $solarSystemRepository,
        private StructureHealthAssessor $healthAssessor,
        private NotificationDispatcher $dispatcher,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function sendFor(int $corporationId): void
    {
        $now = $this->clock->now();
        $recipients = $this->recipientsOf($corporationId);

        foreach ($this->structureRepository->findBy(['corporationId' => $corporationId]) as $structure) {
            $fuelExpiresAt = $structure->getFuelExpiresAt();
            if ($fuelExpiresAt === null) {
                continue;
            }

            $stage = StructureFuelStage::fromFuelDays(($fuelExpiresAt->getTimestamp() - $now->getTimestamp()) / self::SECONDS_PER_DAY);
            if ($stage === null) {
                continue;
            }

            foreach ($recipients as $user) {
                $this->alert($user, $structure, $fuelExpiresAt, $stage, $now);
            }
        }
    }

    /**
     * @return list<User>
     */
    private function recipientsOf(int $corporationId): array
    {
        $users = [];
        foreach ($this->characterRepository->findByCorporationId($corporationId) as $character) {
            $user = $character->getUser();
            $userId = $user?->getId()?->toRfc4122();
            if ($user !== null && $userId !== null && !isset($users[$userId]) && $this->wantsStructureFuelAlerts($user)) {
                $users[$userId] = $user;
            }
        }

        return array_values($users);
    }

    private function wantsStructureFuelAlerts(User $user): bool
    {
        $preference = $this->preferenceRepository->findByUserAndCategory($user, Notification::CATEGORY_STRUCTURE_FUEL);

        return $preference === null || $preference->isEnabled();
    }

    private function alert(User $user, CorporationStructure $structure, \DateTimeImmutable $fuelExpiresAt, StructureFuelStage $stage, \DateTimeImmutable $now): void
    {
        $sent = $this->alertRepository->findOneBy(['user' => $user, 'structureId' => $structure->getStructureId(), 'stage' => $stage]);
        if ($sent !== null && abs($sent->getFuelExpiresAt()->getTimestamp() - $fuelExpiresAt->getTimestamp()) < self::REFUEL_TOLERANCE_SECONDS) {
            return;
        }

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_STRUCTURE_FUEL,
            $this->levelOf($stage),
            $this->titleOf($stage),
            $this->messageOf($stage, $structure, $fuelExpiresAt, $now),
            ['structureId' => $structure->getStructureId(), 'corporationId' => $structure->getCorporationId(), 'stage' => $stage->value],
            self::STRUCTURES_ROUTE,
        );

        $this->entityManager->persist(
            ($sent ?? (new StructureFuelAlert())->setUser($user)->setStructureId($structure->getStructureId())->setStage($stage))
                ->setFuelExpiresAt($fuelExpiresAt)
                ->setSentAt($now),
        );
        $this->entityManager->flush();
    }

    private function levelOf(StructureFuelStage $stage): string
    {
        return match ($stage) {
            StructureFuelStage::Week => Notification::LEVEL_INFO,
            StructureFuelStage::ThreeDays => Notification::LEVEL_WARNING,
            StructureFuelStage::Day => Notification::LEVEL_ERROR,
            StructureFuelStage::Empty => Notification::LEVEL_CRITICAL,
        };
    }

    private function titleOf(StructureFuelStage $stage): string
    {
        return match ($stage) {
            StructureFuelStage::Week => 'Structure fuel under 7 days',
            StructureFuelStage::ThreeDays => 'Structure fuel under 3 days',
            StructureFuelStage::Day => 'Structure fuel under 1 day',
            StructureFuelStage::Empty => 'Structure out of fuel',
        };
    }

    private function messageOf(StructureFuelStage $stage, CorporationStructure $structure, \DateTimeImmutable $fuelExpiresAt, \DateTimeImmutable $now): string
    {
        $subject = $this->subjectOf($structure);
        $outage = $fuelExpiresAt->setTimezone(new \DateTimeZone('UTC'))->format(self::EVE_CLOCK_FORMAT);

        if ($stage === StructureFuelStage::Empty) {
            return sprintf('%s ran out of fuel at %s EVE time.', $subject, $outage);
        }

        $fuelDays = $this->healthAssessor->assess($fuelExpiresAt, [], $now)->fuelDays;

        return sprintf('%s has %s days of fuel left and runs dry at %s EVE time.', $subject, number_format((float) $fuelDays, 1, '.', ''), $outage);
    }

    private function subjectOf(CorporationStructure $structure): string
    {
        $name = $structure->getName() ?? sprintf('Structure %d', $structure->getStructureId());
        $systemId = $structure->getSystemId();
        $systemName = $systemId === null ? null : $this->solarSystemRepository->findBySolarSystemId($systemId)?->getSolarSystemName();

        return $systemName === null ? $name : sprintf('%s in %s', $name, $systemName);
    }
}
