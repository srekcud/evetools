<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Exception\EsiApiException;
use App\Repository\Sde\InvTypeRepository;
use App\Service\ESI\EsiClient;
use App\Service\Intel\Zkillboard\SystemKillmail;
use App\Service\Intel\Zkillboard\SystemKillmails;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use App\Service\Intel\Zkillboard\ZkillboardUnavailableException;

final readonly class IntelRouteDangerReader
{
    public const int MAX_FETCHES_PER_REQUEST = 5;

    public const string STATE_READY = 'ready';
    public const string STATE_PENDING = 'pending';
    public const string STATE_UNKNOWN = 'unknown';

    private const string SYSTEM_ENDPOINT = '/universe/systems/%d/';

    public function __construct(
        private ZkillboardClient $zkillboardClient,
        private EsiClient $esiClient,
        private InvTypeRepository $typeRepository,
    ) {
    }

    /**
     * @param list<int> $solarSystemIds
     *
     * @return array{retryAfterSeconds: ?int, systems: list<array{solarSystemId: int, state: string, hints: ?list<string>, killCount: ?int, lastKillAt: ?string, readAt: ?string}>}
     */
    public function read(array $solarSystemIds): array
    {
        $retryAfterSeconds = null;
        $paused = false;
        $fetches = 0;
        $systems = [];
        foreach (array_values(array_unique($solarSystemIds)) as $solarSystemId) {
            $cached = $this->zkillboardClient->isSystemCached($solarSystemId);
            if ($paused && !$cached) {
                $systems[] = self::unreadSystem($solarSystemId, self::STATE_UNKNOWN);

                continue;
            }
            if (!$cached && self::MAX_FETCHES_PER_REQUEST <= $fetches) {
                $systems[] = self::unreadSystem($solarSystemId, self::STATE_PENDING);

                continue;
            }
            if (!$cached) {
                ++$fetches;
            }

            try {
                $killmails = $this->zkillboardClient->fetchSystemKillmails($solarSystemId);
            } catch (ZkillboardUnavailableException $exception) {
                $paused = true;
                $retryAfterSeconds = $exception->retryAfterSeconds;
                $systems[] = self::unreadSystem($solarSystemId, self::STATE_UNKNOWN);

                continue;
            } catch (\UnexpectedValueException) {
                $systems[] = self::unreadSystem($solarSystemId, self::STATE_UNKNOWN);

                continue;
            }

            try {
                $systems[] = $this->describe($solarSystemId, $killmails);
            } catch (EsiApiException|\UnexpectedValueException) {
                $systems[] = self::unreadSystem($solarSystemId, self::STATE_UNKNOWN);
            }
        }

        return ['retryAfterSeconds' => $retryAfterSeconds, 'systems' => $systems];
    }

    /**
     * @return array{solarSystemId: int, state: string, hints: ?list<string>, killCount: ?int, lastKillAt: ?string, readAt: ?string}
     */
    private function describe(int $solarSystemId, SystemKillmails $systemKillmails): array
    {
        $killTimes = array_map(static fn (SystemKillmail $killmail): int => $killmail->killedAt, $systemKillmails->killmails);
        $hints = [];
        if ([] !== $killTimes) {
            $hints = GateCampHints::of(
                $systemKillmails,
                $this->stargateIdsOf($solarSystemId),
                $this->typeRepository->findGroupNamesByTypeIds(GateCampHints::typeIdsToClassify($systemKillmails)),
            );
        }

        return [
            'solarSystemId' => $solarSystemId,
            'state' => self::STATE_READY,
            'hints' => $hints,
            'killCount' => \count($killTimes),
            'lastKillAt' => [] === $killTimes ? null : self::iso(max($killTimes)),
            'readAt' => self::iso($systemKillmails->readAt),
        ];
    }

    /**
     * @return list<int>
     */
    private function stargateIdsOf(int $solarSystemId): array
    {
        $system = $this->esiClient->getWithCache(\sprintf(self::SYSTEM_ENDPOINT, $solarSystemId));
        $stargateIds = $system['stargates'] ?? null;
        if (!\is_array($stargateIds) || !array_is_list($stargateIds)) {
            throw new \UnexpectedValueException(\sprintf('ESI system %d returned no list of stargates', $solarSystemId));
        }
        foreach ($stargateIds as $stargateId) {
            if (!\is_int($stargateId)) {
                throw new \UnexpectedValueException(\sprintf('ESI system %d returned a stargate that is not an integer', $solarSystemId));
            }
        }

        return $stargateIds;
    }

    /**
     * @return array{solarSystemId: int, state: string, hints: null, killCount: null, lastKillAt: null, readAt: null}
     */
    private static function unreadSystem(int $solarSystemId, string $state): array
    {
        return ['solarSystemId' => $solarSystemId, 'state' => $state, 'hints' => null, 'killCount' => null, 'lastKillAt' => null, 'readAt' => null];
    }

    private static function iso(int $timestamp): string
    {
        return (new \DateTimeImmutable('@'.$timestamp))->format(\DATE_ATOM);
    }
}
