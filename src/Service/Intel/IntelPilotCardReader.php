<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Entity\User;
use App\Service\Intel\Zkillboard\PilotKillboardStats;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use App\Service\Intel\Zkillboard\ZkillboardUnavailableException;

final readonly class IntelPilotCardReader
{
    public const int MAX_TOP_SHIPS = 5;

    private const string CHARACTER_URL_PATTERN = 'https://zkillboard.com/character/%d/';

    public function __construct(
        private ZkillboardClient $zkillboardClient,
        private IntelPilotResolver $pilotResolver,
        private IntelPilotStandingReader $standingReader,
        private IntelPilotProfileReader $profileReader,
        private IntelPilotHotdropReader $hotdropReader,
        private IntelPilotCombatProfileReader $combatProfileReader,
    ) {
    }

    /**
     * @return array{
     *     characterId: int,
     *     name: string,
     *     corporation: array{id: int, name: string},
     *     alliance: array{id: int, name: string}|null,
     *     standing: array{state: string, value: ?float, source: ?string, reason: ?string},
     *     profile: array{ageDays: ?int, securityStatus: ?float, recentCorporationCount: ?int},
     *     zkillboard: array{state: string, retryAfterSeconds: ?int, score: ?int, level: ?string, shipsDestroyed: ?int, shipsLost: ?int, recentKills: ?int, topShips: list<array{shipTypeId: int, shipName: string, groupName: string, kills: int}>, hints: list<string>, hotdrop: array{state: string, retryAfterSeconds: ?int, hints: list<string>, unknownHints: list<string>}, combat: array{state: string, retryAfterSeconds: ?int, killCount: ?int, soloPercentage: ?int, averageGangSize: ?float, hourlyKills: list<int>, systems: list<array{solarSystemId: int, solarSystemName: ?string, kills: int}>, ships: list<array{shipTypeId: int, shipName: ?string, kills: int}>}, url: string},
     * }|null
     */
    public function read(User $user, int $characterId): ?array
    {
        $pilot = $this->pilotResolver->resolveById($characterId);
        if (null === $pilot) {
            return null;
        }

        $standings = $this->standingReader->standingsFor($user, [['characterId' => $characterId, 'corporationId' => $pilot['corporationId'], 'allianceId' => $pilot['allianceId']]]);

        return [
            'characterId' => $characterId,
            'name' => $pilot['name'],
            'corporation' => ['id' => $pilot['corporationId'], 'name' => $pilot['corporationName']],
            'alliance' => null === $pilot['allianceId'] || null === $pilot['allianceName'] ? null : ['id' => $pilot['allianceId'], 'name' => $pilot['allianceName']],
            'standing' => $standings[$characterId],
            'profile' => $this->profileReader->read($characterId),
            'zkillboard' => $this->killboardOf($characterId),
        ];
    }

    /**
     * @return array{state: string, retryAfterSeconds: ?int, score: ?int, level: ?string, shipsDestroyed: ?int, shipsLost: ?int, recentKills: ?int, topShips: list<array{shipTypeId: int, shipName: string, groupName: string, kills: int}>, hints: list<string>, hotdrop: array{state: string, retryAfterSeconds: ?int, hints: list<string>, unknownHints: list<string>}, combat: array{state: string, retryAfterSeconds: ?int, killCount: ?int, soloPercentage: ?int, averageGangSize: ?float, hourlyKills: list<int>, systems: list<array{solarSystemId: int, solarSystemName: ?string, kills: int}>, ships: list<array{shipTypeId: int, shipName: ?string, kills: int}>}, url: string}
     */
    private function killboardOf(int $characterId): array
    {
        $url = \sprintf(self::CHARACTER_URL_PATTERN, $characterId);
        try {
            $stats = $this->zkillboardClient->fetchStats($characterId);
        } catch (ZkillboardUnavailableException $exception) {
            return self::withoutStats(IntelPilotDangerReader::STATE_UNAVAILABLE, $exception->retryAfterSeconds, $url);
        } catch (\UnexpectedValueException) {
            return self::withoutStats(IntelPilotDangerReader::STATE_UNAVAILABLE, null, $url);
        }

        if (null === $stats) {
            return self::withoutStats(IntelPilotDangerReader::STATE_UNKNOWN, null, $url);
        }

        $score = PilotDangerScore::score($stats->shipsDestroyed, $stats->shipsLost, $stats->recentKills);

        return [
            'state' => IntelPilotDangerReader::STATE_READY,
            'retryAfterSeconds' => null,
            'score' => $score,
            'level' => PilotDangerScore::levelOf($score),
            'shipsDestroyed' => $stats->shipsDestroyed,
            'shipsLost' => $stats->shipsLost,
            'recentKills' => $stats->recentKills,
            'topShips' => self::topShipsOf($stats),
            'hints' => PilotHints::of($stats),
            'hotdrop' => $this->hotdropReader->read($characterId),
            'combat' => $this->combatProfileReader->read($characterId),
            'url' => $url,
        ];
    }

    /**
     * @return list<array{shipTypeId: int, shipName: string, groupName: string, kills: int}>
     */
    private static function topShipsOf(PilotKillboardStats $stats): array
    {
        return array_map(
            static fn (array $ship): array => ['shipTypeId' => $ship['shipTypeId'], 'shipName' => $ship['shipName'], 'groupName' => $ship['groupName'], 'kills' => $ship['kills']],
            \array_slice($stats->topShips, 0, self::MAX_TOP_SHIPS),
        );
    }

    /**
     * @return array{state: string, retryAfterSeconds: ?int, score: null, level: null, shipsDestroyed: null, shipsLost: null, recentKills: null, topShips: array{}, hints: array{}, hotdrop: array{state: string, retryAfterSeconds: ?int, hints: list<string>, unknownHints: list<string>}, combat: array{state: string, retryAfterSeconds: ?int, killCount: null, soloPercentage: null, averageGangSize: null, hourlyKills: array{}, systems: array{}, ships: array{}}, url: string}
     */
    private static function withoutStats(string $state, ?int $retryAfterSeconds, string $url): array
    {
        return [
            'state' => $state,
            'retryAfterSeconds' => $retryAfterSeconds,
            'score' => null,
            'level' => null,
            'shipsDestroyed' => null,
            'shipsLost' => null,
            'recentKills' => null,
            'topShips' => [],
            'hints' => [],
            'hotdrop' => IntelPilotHotdropReader::withoutReading($state, $retryAfterSeconds),
            'combat' => IntelPilotCombatProfileReader::withoutReading($state, $retryAfterSeconds),
            'url' => $url,
        ];
    }
}
