<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use App\Service\Intel\Zkillboard\ZkillboardUnavailableException;

final readonly class IntelPilotCombatProfileReader
{
    public function __construct(
        private ZkillboardClient $zkillboardClient,
        private InvTypeRepository $typeRepository,
        private MapSolarSystemRepository $solarSystemRepository,
    ) {
    }

    /**
     * @return array{state: string, retryAfterSeconds: ?int, killCount: ?int, soloPercentage: ?int, averageGangSize: ?float, hourlyKills: list<int>, systems: list<array{solarSystemId: int, solarSystemName: ?string, kills: int}>, ships: list<array{shipTypeId: int, shipName: ?string, kills: int}>}
     */
    public function read(int $characterId): array
    {
        try {
            $kills = $this->zkillboardClient->fetchKills($characterId);
        } catch (ZkillboardUnavailableException $exception) {
            return self::withoutReading(IntelPilotDangerReader::STATE_UNAVAILABLE, $exception->retryAfterSeconds);
        } catch (\UnexpectedValueException) {
            return self::withoutReading(IntelPilotDangerReader::STATE_UNAVAILABLE, null);
        }

        $profile = PilotCombatProfile::of($kills);
        if (null === $profile) {
            return self::withoutReading(IntelPilotDangerReader::STATE_UNKNOWN, null);
        }

        $systemNames = $this->solarSystemRepository->findWithRegionBySolarSystemIds(array_column($profile['systems'], 'solarSystemId'));
        $shipNames = $this->typeRepository->findNamesByTypeIds(array_column($profile['ships'], 'shipTypeId'));

        return [
            'state' => IntelPilotDangerReader::STATE_READY,
            'retryAfterSeconds' => null,
            'killCount' => $profile['killCount'],
            'soloPercentage' => $profile['soloPercentage'],
            'averageGangSize' => $profile['averageGangSize'],
            'hourlyKills' => $profile['hourlyKills'],
            'systems' => array_map(
                static fn (array $system): array => ['solarSystemId' => $system['solarSystemId'], 'solarSystemName' => $systemNames[$system['solarSystemId']]['solarSystemName'] ?? null, 'kills' => $system['kills']],
                $profile['systems'],
            ),
            'ships' => array_map(
                static fn (array $ship): array => ['shipTypeId' => $ship['shipTypeId'], 'shipName' => $shipNames[$ship['shipTypeId']] ?? null, 'kills' => $ship['kills']],
                $profile['ships'],
            ),
        ];
    }

    /**
     * @return array{state: string, retryAfterSeconds: ?int, killCount: null, soloPercentage: null, averageGangSize: null, hourlyKills: array{}, systems: array{}, ships: array{}}
     */
    public static function withoutReading(string $state, ?int $retryAfterSeconds): array
    {
        return [
            'state' => $state,
            'retryAfterSeconds' => $retryAfterSeconds,
            'killCount' => null,
            'soloPercentage' => null,
            'averageGangSize' => null,
            'hourlyKills' => [],
            'systems' => [],
            'ships' => [],
        ];
    }
}
