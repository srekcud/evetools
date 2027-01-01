<?php

declare(strict_types=1);

namespace App\Service\Industry;

use App\Entity\IndustryStructureConfig;
use App\Entity\Notification;
use App\Entity\SystemCostIndexReading;
use App\Entity\User;
use App\Industry\Application\SystemCostIndices;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\CostIndexRise;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\SystemCostIndexReadingRepository;
use App\Service\Notification\NotificationDispatcher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

readonly class CostIndexWatcher
{
    public const int HISTORY_DAYS = 30;

    private const string TITLE_TEMPLATE = 'Cost index up in %s';
    private const string MESSAGE_TEMPLATE = 'The %s cost index of %s rose from %s %% to %s %% since the last daily reading. Your structures there: %s.';
    private const string ROUTE = '/industry/factory';
    private const string DAY_FORMAT = 'Y-m-d';
    private const int PERCENT_DECIMALS = 2;
    private const float PERCENT = 100.0;

    public function __construct(
        private IndustryStructureConfigRepository $structureConfigRepository,
        private SystemCostIndices $costIndices,
        private SystemCostIndexReadingRepository $readingRepository,
        private MapSolarSystemRepository $solarSystemRepository,
        private NotificationDispatcher $dispatcher,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function recordAndAlert(): int
    {
        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $today = $now->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0);
        $watchedSystems = $this->watchedSystems();

        $alerts = 0;
        if ([] !== $watchedSystems) {
            $history = $this->historyBySystemAndActivity(array_keys($watchedSystems), $today);
            $systemNames = $this->systemNames(array_keys($watchedSystems));
            foreach ($watchedSystems as $solarSystemId => $structures) {
                foreach (ActivityKind::cases() as $activity) {
                    $alerts += $this->recordOne($solarSystemId, $activity, $history[$solarSystemId][$activity->name] ?? [], $today, $now, $structures, $systemNames[$solarSystemId] ?? (string) $solarSystemId);
                }
            }
            $this->entityManager->flush();
        }

        $this->readingRepository->deleteBefore($today->modify(\sprintf('-%d days', self::HISTORY_DAYS)));

        return $alerts;
    }

    /**
     * @param array<string, SystemCostIndexReading> $readingsByDay
     * @param list<IndustryStructureConfig> $structures
     */
    private function recordOne(int $solarSystemId, ActivityKind $activity, array $readingsByDay, \DateTimeImmutable $today, \DateTimeImmutable $now, array $structures, string $systemName): int
    {
        $currentCostIndex = $this->costIndices->costIndexOf($solarSystemId, $activity);
        if (null === $currentCostIndex) {
            return 0;
        }

        $todayKey = $today->format(self::DAY_FORMAT);
        $reading = $readingsByDay[$todayKey] ?? null;
        if (null === $reading) {
            $reading = new SystemCostIndexReading($solarSystemId, $activity->name, $today, $currentCostIndex);
            $this->entityManager->persist($reading);
        } else {
            $reading->updateCostIndex($currentCostIndex);
        }

        unset($readingsByDay[$todayKey]);
        $previousReading = [] === $readingsByDay ? null : $readingsByDay[array_key_last($readingsByDay)];
        if (null === $previousReading || null !== $reading->getAlertedAt() || !CostIndexRise::exceedsAlertThreshold($previousReading->getCostIndex(), $currentCostIndex)) {
            return 0;
        }

        $reading->markAlerted($now);
        $this->notifyOwners($structures, $activity, $systemName, $solarSystemId, $previousReading->getCostIndex(), $currentCostIndex);

        return 1;
    }

    /**
     * @param list<IndustryStructureConfig> $structures
     */
    private function notifyOwners(array $structures, ActivityKind $activity, string $systemName, int $solarSystemId, float $previousCostIndex, float $currentCostIndex): void
    {
        /** @var array<string, User> $owners */
        $owners = [];
        /** @var array<string, list<string>> $structureNamesByOwner */
        $structureNamesByOwner = [];
        foreach ($structures as $structure) {
            $ownerId = $structure->getUser()->getId()?->toRfc4122() ?? throw new \LogicException('A structure owner must be persisted.');
            $owners[$ownerId] = $structure->getUser();
            $structureNamesByOwner[$ownerId][] = $structure->getName();
        }

        foreach ($owners as $ownerId => $owner) {
            $this->dispatcher->dispatch(
                $owner,
                Notification::CATEGORY_INDUSTRY,
                Notification::LEVEL_WARNING,
                \sprintf(self::TITLE_TEMPLATE, $systemName),
                \sprintf(
                    self::MESSAGE_TEMPLATE,
                    self::labelOf($activity),
                    $systemName,
                    self::percentOf($previousCostIndex),
                    self::percentOf($currentCostIndex),
                    implode(', ', $structureNamesByOwner[$ownerId]),
                ),
                [
                    'solarSystemId' => $solarSystemId,
                    'activity' => $activity->name,
                    'previousCostIndex' => $previousCostIndex,
                    'currentCostIndex' => $currentCostIndex,
                ],
                self::ROUTE,
            );
        }
    }

    /**
     * @return array<int, list<IndustryStructureConfig>>
     */
    private function watchedSystems(): array
    {
        $structuresBySystem = [];
        foreach ($this->structureConfigRepository->findProductionStructuresWithSolarSystem() as $structure) {
            $solarSystemId = $structure->getSolarSystemId() ?? throw new \LogicException('A watched structure must have a solar system.');
            $structuresBySystem[$solarSystemId][] = $structure;
        }

        return $structuresBySystem;
    }

    /**
     * @param list<int> $solarSystemIds
     *
     * @return array<int, array<string, array<string, SystemCostIndexReading>>>
     */
    private function historyBySystemAndActivity(array $solarSystemIds, \DateTimeImmutable $today): array
    {
        $history = [];
        $since = $today->modify(\sprintf('-%d days', self::HISTORY_DAYS));
        foreach ($this->readingRepository->findSince($solarSystemIds, $since) as $reading) {
            $history[$reading->getSolarSystemId()][$reading->getActivity()][$reading->getReadOn()->format(self::DAY_FORMAT)] = $reading;
        }

        return $history;
    }

    /**
     * @param list<int> $solarSystemIds
     *
     * @return array<int, string>
     */
    private function systemNames(array $solarSystemIds): array
    {
        $names = [];
        foreach ($this->solarSystemRepository->findWithRegionBySolarSystemIds($solarSystemIds) as $solarSystemId => $system) {
            $names[$solarSystemId] = $system['solarSystemName'];
        }

        return $names;
    }

    private static function percentOf(float $costIndex): string
    {
        return number_format($costIndex * self::PERCENT, self::PERCENT_DECIMALS, '.', '');
    }

    private static function labelOf(ActivityKind $activity): string
    {
        return match ($activity) {
            ActivityKind::Manufacturing => 'manufacturing',
            ActivityKind::Reaction => 'reaction',
            ActivityKind::Copying => 'copying',
            ActivityKind::Invention => 'invention',
            ActivityKind::ResearchMaterial => 'material efficiency research',
            ActivityKind::ResearchTime => 'time efficiency research',
        };
    }
}
