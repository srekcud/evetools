<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Entity\User;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use App\Service\Intel\Zkillboard\ZkillboardUnavailableException;

final readonly class IntelPilotDangerReader
{
    public const int MAX_FETCHES_PER_REQUEST = 5;

    public const string STATE_READY = 'ready';
    public const string STATE_UNKNOWN = 'unknown';
    public const string STATE_PENDING = 'pending';
    public const string STATE_UNAVAILABLE = 'unavailable';

    public function __construct(
        private ZkillboardClient $zkillboardClient,
        private IntelPilotResolver $pilotResolver,
        private IntelPilotStandingReader $standingReader,
    ) {
    }

    /**
     * @param list<int> $characterIds
     *
     * @return array{retryAfterSeconds: ?int, pilots: list<array{characterId: int, state: string, score: ?int, level: ?string, shipsDestroyed: ?int, shipsLost: ?int, standing: array{state: string, value: ?float, source: ?string, reason: ?string}}>}
     */
    public function read(User $user, array $characterIds): array
    {
        $characterIds = array_values(array_unique($characterIds));
        $affiliations = $this->pilotResolver->affiliationsOf($characterIds);
        $standings = $this->standingReader->standingsFor($user, $this->affiliatedPilots($affiliations));

        $retryAfterSeconds = null;
        $unavailable = false;
        $fetches = 0;
        $pilots = [];
        foreach ($characterIds as $characterId) {
            if (!isset($affiliations[$characterId])) {
                $standing = IntelPilotStandingReader::unknown(IntelPilotStandingReader::REASON_UNAVAILABLE);
                $pilots[] = self::pilot($characterId, self::STATE_UNKNOWN, $standing);

                continue;
            }

            $standing = $standings[$characterId];
            $cached = $this->zkillboardClient->isCached($characterId);
            if ($unavailable && !$cached) {
                $pilots[] = self::pilot($characterId, self::STATE_UNAVAILABLE, $standing);

                continue;
            }
            if (!$cached && self::MAX_FETCHES_PER_REQUEST <= $fetches) {
                $pilots[] = self::pilot($characterId, self::STATE_PENDING, $standing);

                continue;
            }
            if (!$cached) {
                ++$fetches;
            }

            try {
                $stats = $this->zkillboardClient->fetchStats($characterId);
            } catch (ZkillboardUnavailableException $exception) {
                $unavailable = true;
                $retryAfterSeconds = $exception->retryAfterSeconds;
                $pilots[] = self::pilot($characterId, self::STATE_UNAVAILABLE, $standing);

                continue;
            } catch (\UnexpectedValueException) {
                $pilots[] = self::pilot($characterId, self::STATE_UNAVAILABLE, $standing);

                continue;
            }

            if (null === $stats) {
                $pilots[] = self::pilot($characterId, self::STATE_UNKNOWN, $standing);

                continue;
            }
            $score = PilotDangerScore::score($stats->shipsDestroyed, $stats->shipsLost, $stats->recentKills);
            $pilots[] = [
                'characterId' => $characterId,
                'state' => self::STATE_READY,
                'score' => $score,
                'level' => PilotDangerScore::levelOf($score),
                'shipsDestroyed' => $stats->shipsDestroyed,
                'shipsLost' => $stats->shipsLost,
                'standing' => $standing,
            ];
        }

        return ['retryAfterSeconds' => $retryAfterSeconds, 'pilots' => $pilots];
    }

    /**
     * @param array<int, array{corporationId: int, allianceId: int|null}> $affiliations
     *
     * @return list<array{characterId: int, corporationId: int, allianceId: ?int}>
     */
    private function affiliatedPilots(array $affiliations): array
    {
        $pilots = [];
        foreach ($affiliations as $characterId => $affiliation) {
            $pilots[] = ['characterId' => $characterId, 'corporationId' => $affiliation['corporationId'], 'allianceId' => $affiliation['allianceId']];
        }

        return $pilots;
    }

    /**
     * @param array{state: string, value: ?float, source: ?string, reason: ?string} $standing
     *
     * @return array{characterId: int, state: string, score: null, level: null, shipsDestroyed: null, shipsLost: null, standing: array{state: string, value: ?float, source: ?string, reason: ?string}}
     */
    private static function pilot(int $characterId, string $state, array $standing): array
    {
        return ['characterId' => $characterId, 'state' => $state, 'score' => null, 'level' => null, 'shipsDestroyed' => null, 'shipsLost' => null, 'standing' => $standing];
    }
}
