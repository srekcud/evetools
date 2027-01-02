<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Entity\User;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Mercure\MercurePublisherService;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final readonly class IntelRelay
{
    private const int MAXIMUM_FUTURE_SECONDS = 300;
    private const int MILLISECONDS_PER_SECOND = 1000;

    public function __construct(
        private MapSolarSystemRepository $solarSystemRepository,
        private IntelRelayBuffer $buffer,
        private MercurePublisherService $mercurePublisher,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<array{solarSystemId: int, status: string, hostileCount: int|null, pilots: list<string>, ships: list<string>, pilotShips: list<array{pilot: string, ships: list<string>}>, channel: string, at: int}> $reports
     *
     * @return list<array<string, mixed>>
     */
    public function publish(User $user, array $reports): array
    {
        $corporationId = $this->corporationIdOf($user);
        $nowMs = $this->nowMs();
        $oldestAcceptedMs = $nowMs - IntelRelayBuffer::LIFETIME_SECONDS * self::MILLISECONDS_PER_SECOND;
        $latestAcceptedMs = $nowMs + self::MAXIMUM_FUTURE_SECONDS * self::MILLISECONDS_PER_SECOND;

        $published = [];
        foreach ($reports as $report) {
            $solarSystem = $this->solarSystemRepository->findBySolarSystemId($report['solarSystemId'])
                ?? throw new UnprocessableEntityHttpException(\sprintf('Unknown solar system %d', $report['solarSystemId']));
            if ($report['at'] < $oldestAcceptedMs || $latestAcceptedMs < $report['at']) {
                throw new UnprocessableEntityHttpException('A report is older than its lifetime or too far in the future');
            }

            $published[] = [
                'solarSystemId' => $report['solarSystemId'],
                'solarSystemName' => $solarSystem->getSolarSystemName(),
                'status' => $report['status'],
                'hostileCount' => $report['hostileCount'],
                'pilots' => $report['pilots'],
                'ships' => $report['ships'],
                'pilotShips' => $report['pilotShips'],
                'channel' => $report['channel'],
                'at' => $report['at'],
            ];
        }

        $this->buffer->add($corporationId, $published, $nowMs);
        $this->mercurePublisher->publishIntelRelay($corporationId, $published);

        return $published;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(User $user): array
    {
        return $this->buffer->recent($this->corporationIdOf($user), $this->nowMs());
    }

    private function corporationIdOf(User $user): int
    {
        return $user->getCorporationId()
            ?? throw new ConflictHttpException('The corporation of the main character is unknown, intel cannot be relayed');
    }

    private function nowMs(): int
    {
        return (int) $this->clock->now()->format('Uv');
    }
}
