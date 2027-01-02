<?php

declare(strict_types=1);

namespace App\Service\Notification;

use App\Constant\EveConstants;
use App\Dto\CharacterNotification;
use App\Entity\Character;
use App\Entity\Notification;
use App\Entity\StructureNotificationReceipt;
use App\Entity\User;
use App\Enum\StructureNotificationType;
use App\Enum\StructureTimerKind;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\StructureNotificationReceiptRepository;
use App\Service\ESI\CharacterNotificationsService;
use App\Service\StructureTimer\ReinforcementTimer;
use App\Service\StructureTimer\StructureTimerRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

class StructureNotificationRelay
{
    private const string MAX_AGE = '-24 hours';
    private const string ESI_TIMESTAMP_FORMAT = 'Y-m-d\TH:i:sp';
    private const int SHOW_INFO_STRUCTURE_ID_INDEX = 2;
    private const int TIME_LEFT_UNITS_PER_SECOND = 10_000_000;
    private const int MAX_TIMER_SECONDS = 2_592_000;
    private const int MAX_INTEGER_COLUMN_VALUE = 2_147_483_647;

    public function __construct(
        private readonly CharacterNotificationsService $notificationsService,
        private readonly StructureNotificationReceiptRepository $receiptRepository,
        private readonly NotificationDispatcher $dispatcher,
        private readonly InvTypeRepository $typeRepository,
        private readonly MapSolarSystemRepository $solarSystemRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly StructureTimerRecorder $timerRecorder,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function relayUser(User $user): StructureNotificationRelayReport
    {
        $report = new StructureNotificationRelayReport();
        $seenNotificationIds = [];

        foreach ($user->getCharacters() as $character) {
            if (!$this->canReadNotifications($character)) {
                continue;
            }

            try {
                $notifications = $this->notificationsService->getNotifications($character);
            } catch (\Throwable $failure) {
                $this->logger->warning('Structure notifications read failed for a character', [
                    'eveCharacterId' => $character->getEveCharacterId(),
                    'error' => $failure->getMessage(),
                ]);
                $report = $report->merge(new StructureNotificationRelayReport(characters: 1, failedCharacters: 1));

                continue;
            }

            $characterReport = new StructureNotificationRelayReport(characters: 1);
            foreach ($notifications as $notification) {
                $characterReport = $characterReport->merge($this->relayNotification($user, $character, $notification, $seenNotificationIds));
            }
            $report = $report->merge($characterReport);
        }

        return $report;
    }

    private function canReadNotifications(Character $character): bool
    {
        return $character->isAuthValid() && $character->getEveToken()?->hasScope(EveConstants::CHARACTER_NOTIFICATIONS_SCOPE) === true;
    }

    /**
     * @param array<int, true> $seenNotificationIds
     */
    private function relayNotification(User $user, Character $character, CharacterNotification $notification, array &$seenNotificationIds): StructureNotificationRelayReport
    {
        $type = StructureNotificationType::tryFrom($notification->type);
        if ($type === null) {
            return new StructureNotificationRelayReport(ignoredUnknownType: 1);
        }

        $notifiedAt = \DateTimeImmutable::createFromFormat(self::ESI_TIMESTAMP_FORMAT, $notification->timestamp);
        if ($notifiedAt === false) {
            return $this->unreadable($notification, 'unparsable timestamp');
        }

        if ($notifiedAt < $this->clock->now()->modify(self::MAX_AGE)) {
            return new StructureNotificationRelayReport(stale: 1);
        }

        if (isset($seenNotificationIds[$notification->notificationId]) || $this->receiptRepository->hasReceipt($user, $notification->notificationId)) {
            return new StructureNotificationRelayReport(duplicates: 1);
        }

        $details = $this->readDetails($notification);
        if ($details === null) {
            return $this->unreadable($notification, 'no readable structure details');
        }

        $seenNotificationIds[$notification->notificationId] = true;
        $this->entityManager->persist(new StructureNotificationReceipt($user, $notification->notificationId, $this->clock->now()));
        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_STRUCTURE_ALERT,
            $type->level(),
            $type->title(),
            $this->describe($details['structureTypeId'], $details['solarSystemId']),
            [
                'notificationId' => $notification->notificationId,
                'type' => $type->value,
                'structureId' => $details['structureId'],
                'solarSystemId' => $details['solarSystemId'],
                'corporationId' => $character->getCorporationId(),
                'notifiedAt' => $notifiedAt->format(\DateTimeInterface::ATOM),
            ],
        );
        $this->entityManager->flush();

        return new StructureNotificationRelayReport(
            relayed: 1,
            timers: $this->recordTimer($type, $character, $notification, $notifiedAt, $details) ? 1 : 0,
        );
    }

    /**
     * @param array{solarSystemId: int|null, structureTypeId: int|null, structureId: int|null, timeLeft: int|null} $details
     */
    private function recordTimer(StructureNotificationType $type, Character $character, CharacterNotification $notification, \DateTimeImmutable $notifiedAt, array $details): bool
    {
        $kind = StructureTimerKind::fromNotificationType($type);
        if ($kind === null || !$character->isInPlayerCorporation()) {
            return false;
        }

        $timeLeft = $details['timeLeft'];
        $secondsLeft = $timeLeft === null ? null : intdiv($timeLeft, self::TIME_LEFT_UNITS_PER_SECOND);
        if ($secondsLeft === null || $secondsLeft <= 0 || $secondsLeft > self::MAX_TIMER_SECONDS) {
            $this->logger->warning('Structure reinforcement notification has no readable exit time', [
                'notificationId' => $notification->notificationId,
                'type' => $notification->type,
            ]);

            return false;
        }

        return $this->timerRecorder->recordReinforcement(new ReinforcementTimer(
            $character->getCorporationId(),
            $kind,
            $notifiedAt->modify(\sprintf('+%d seconds', $secondsLeft)),
            $notification->notificationId,
            $details['structureId'],
            $details['structureTypeId'],
            $details['solarSystemId'],
        ));
    }

    private function unreadable(CharacterNotification $notification, string $reason): StructureNotificationRelayReport
    {
        $this->logger->warning('Structure notification is unreadable', [
            'notificationId' => $notification->notificationId,
            'type' => $notification->type,
            'reason' => $reason,
        ]);

        return new StructureNotificationRelayReport(unreadable: 1);
    }

    /**
     * @return array{solarSystemId: int|null, structureTypeId: int|null, structureId: int|null, timeLeft: int|null}|null
     */
    private function readDetails(CharacterNotification $notification): ?array
    {
        try {
            $payload = Yaml::parse($notification->text);
        } catch (ParseException) {
            return null;
        }
        if (!\is_array($payload)) {
            return null;
        }

        $solarSystemId = $this->columnIntegerOrNull($payload['solarsystemID'] ?? null);
        $structureTypeId = $this->columnIntegerOrNull($payload['structureTypeID'] ?? null);
        if ($solarSystemId === null && $structureTypeId === null) {
            return null;
        }

        $showInfoData = $payload['structureShowInfoData'] ?? null;

        return [
            'solarSystemId' => $solarSystemId,
            'structureTypeId' => $structureTypeId,
            'structureId' => $this->integerOrNull($payload['structureID'] ?? (\is_array($showInfoData) ? $showInfoData[self::SHOW_INFO_STRUCTURE_ID_INDEX] ?? null : null)),
            'timeLeft' => $this->integerOrNull($payload['timeLeft'] ?? null),
        ];
    }

    private function integerOrNull(mixed $value): ?int
    {
        return \is_int($value) ? $value : null;
    }

    private function columnIntegerOrNull(mixed $value): ?int
    {
        $integer = $this->integerOrNull($value);

        return $integer !== null && $integer >= 1 && $integer <= self::MAX_INTEGER_COLUMN_VALUE ? $integer : null;
    }

    private function describe(?int $structureTypeId, ?int $solarSystemId): string
    {
        return \sprintf('%s in %s', $this->structureTypeName($structureTypeId), $this->solarSystemName($solarSystemId));
    }

    private function structureTypeName(?int $structureTypeId): string
    {
        if ($structureTypeId === null) {
            return 'Unknown structure type';
        }

        return $this->typeRepository->findByTypeId($structureTypeId)?->getTypeName() ?? 'Structure type #' . $structureTypeId;
    }

    private function solarSystemName(?int $solarSystemId): string
    {
        if ($solarSystemId === null) {
            return 'unknown system';
        }

        return $this->solarSystemRepository->findBySolarSystemId($solarSystemId)?->getSolarSystemName() ?? 'System #' . $solarSystemId;
    }
}
