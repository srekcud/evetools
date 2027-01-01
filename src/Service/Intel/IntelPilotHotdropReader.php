<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Repository\Sde\InvTypeRepository;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use App\Service\Intel\Zkillboard\ZkillboardUnavailableException;
use Symfony\Component\Clock\ClockInterface;

final readonly class IntelPilotHotdropReader
{
    public function __construct(
        private ZkillboardClient $zkillboardClient,
        private InvTypeRepository $typeRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array{state: string, retryAfterSeconds: ?int, hints: list<string>, unknownHints: list<string>}
     */
    public function read(int $characterId): array
    {
        try {
            $kills = $this->zkillboardClient->fetchKills($characterId);
            $losses = $this->zkillboardClient->fetchLosses($characterId);
        } catch (ZkillboardUnavailableException $exception) {
            return self::withoutReading(IntelPilotDangerReader::STATE_UNAVAILABLE, $exception->retryAfterSeconds);
        } catch (\UnexpectedValueException) {
            return self::withoutReading(IntelPilotDangerReader::STATE_UNAVAILABLE, null);
        }

        if ([] === $kills && [] === $losses) {
            return self::withoutReading(IntelPilotDangerReader::STATE_UNKNOWN, null);
        }

        $now = $this->clock->now()->getTimestamp();
        $typeIds = HotdropHints::typeIdsToClassify($kills, $losses, $now);
        $reading = HotdropHints::of($kills, $losses, $now, $this->typeRepository->findGroupNamesByTypeIds($typeIds), $this->typeRepository->findNamesByTypeIds($typeIds));

        return ['state' => IntelPilotDangerReader::STATE_READY, 'retryAfterSeconds' => null, 'hints' => $reading['hints'], 'unknownHints' => $reading['unknownHints']];
    }

    /**
     * @return array{state: string, retryAfterSeconds: ?int, hints: list<string>, unknownHints: list<string>}
     */
    public static function withoutReading(string $state, ?int $retryAfterSeconds): array
    {
        return ['state' => $state, 'retryAfterSeconds' => $retryAfterSeconds, 'hints' => [], 'unknownHints' => HotdropHints::ALL];
    }
}
