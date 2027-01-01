<?php

declare(strict_types=1);

namespace App\Service\Intel\Zkillboard;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class ZkillboardClient
{
    public const string USER_AGENT = 'evetools (https://github.com/srekcud/evetools)';
    public const int DEFAULT_RETRY_AFTER_SECONDS = 60;
    public const int MAXIMUM_RETRY_AFTER_SECONDS = 3600;

    private const string STATS_PATH = '/api/stats/characterID/%d/kills/';
    private const string SYSTEM_KILLMAILS_PATH = '/api/solarSystemID/%d/pastSeconds/3600/';
    private const string KILLS_PATH = '/api/kills/characterID/%d/';
    private const string LOSSES_PATH = '/api/losses/characterID/%d/';
    private const string CACHE_KEY_PREFIX = 'intel_zkill_';
    private const string SYSTEM_CACHE_KEY_PREFIX = 'intel_zkill_system_';
    private const string KILLS_CACHE_KEY_PREFIX = 'intel_zkill_kills_v2_';
    private const string LOSSES_CACHE_KEY_PREFIX = 'intel_zkill_losses_v2_';
    private const int FIRST_HIGH_SLOT_FLAG = 27;
    private const int LAST_HIGH_SLOT_FLAG = 34;
    private const string BLOCKED_UNTIL_CACHE_KEY = 'intel_zkill_blocked_until';
    private const int CACHE_LIFETIME_SECONDS = 3600;
    private const int REQUEST_TIMEOUT_SECONDS = 5;
    private const int STATUS_OK = 200;
    private const array LIMIT_STATUS_CODES = [429, 503];
    private const int RECENT_KILLS_WHEN_INACTIVE = 0;
    private const string SHIP_LIST_TYPE = 'shipType';
    private const string LOCATION_LIST_TYPE = 'location';
    private const string STARGATE_LOCATION_PREFIX = 'Stargate (';

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
        private string $baseUrl,
    ) {
    }

    public function isCached(int $characterId): bool
    {
        return $this->cache->getItem(self::cacheKey($characterId))->isHit();
    }

    public function isSystemCached(int $solarSystemId): bool
    {
        return $this->cache->getItem(self::SYSTEM_CACHE_KEY_PREFIX.$solarSystemId)->isHit();
    }

    public function fetchSystemKillmails(int $solarSystemId): SystemKillmails
    {
        $item = $this->cache->getItem(self::SYSTEM_CACHE_KEY_PREFIX.$solarSystemId);
        if ($item->isHit()) {
            return $item->get()['killmails'];
        }

        $this->assertNotBlocked();
        $killmails = new SystemKillmails(
            $this->clock->now()->getTimestamp(),
            $this->parseSystemKillmails($this->download($this->baseUrl.\sprintf(self::SYSTEM_KILLMAILS_PATH, $solarSystemId))),
        );
        $item->set(['killmails' => $killmails])->expiresAfter(self::CACHE_LIFETIME_SECONDS);
        $this->cache->save($item);

        return $killmails;
    }

    /**
     * @return list<PilotKillmail>
     */
    public function fetchKills(int $characterId): array
    {
        return $this->fetchPilotKillmails(self::KILLS_CACHE_KEY_PREFIX, self::KILLS_PATH, $characterId, false);
    }

    /**
     * @return list<PilotKillmail>
     */
    public function fetchLosses(int $characterId): array
    {
        return $this->fetchPilotKillmails(self::LOSSES_CACHE_KEY_PREFIX, self::LOSSES_PATH, $characterId, true);
    }

    public function fetchStats(int $characterId): ?PilotKillboardStats
    {
        $item = $this->cache->getItem(self::cacheKey($characterId));
        if ($item->isHit()) {
            return $item->get()['stats'];
        }

        $this->assertNotBlocked();
        $stats = $this->parse($this->download($this->baseUrl.\sprintf(self::STATS_PATH, $characterId)));
        $item->set(['stats' => $stats])->expiresAfter(self::CACHE_LIFETIME_SECONDS);
        $this->cache->save($item);

        return $stats;
    }

    /**
     * @return list<PilotKillmail>
     */
    private function fetchPilotKillmails(string $cacheKeyPrefix, string $path, int $characterId, bool $pilotIsVictim): array
    {
        $item = $this->cache->getItem($cacheKeyPrefix.$characterId);
        if ($item->isHit()) {
            return $item->get()['killmails'];
        }

        $this->assertNotBlocked();
        $killmails = $this->parsePilotKillmails($this->download($this->baseUrl.\sprintf($path, $characterId)), $characterId, $pilotIsVictim);
        $item->set(['killmails' => $killmails])->expiresAfter(self::CACHE_LIFETIME_SECONDS);
        $this->cache->save($item);

        return $killmails;
    }

    private function assertNotBlocked(): void
    {
        $blockedUntil = $this->cache->getItem(self::BLOCKED_UNTIL_CACHE_KEY);
        if (!$blockedUntil->isHit()) {
            return;
        }

        $deadline = $blockedUntil->get();
        if (!\is_int($deadline)) {
            throw new \UnexpectedValueException('The zKillboard pause deadline in the cache is not a timestamp');
        }

        $remainingSeconds = $deadline - $this->clock->now()->getTimestamp();
        if (0 < $remainingSeconds) {
            throw new ZkillboardUnavailableException('zKillboard asked for a pause', $remainingSeconds);
        }
    }

    /**
     * @return array<mixed>
     */
    private function download(string $url): array
    {
        try {
            $response = $this->httpClient->request('GET', $url, ['headers' => ['User-Agent' => self::USER_AGENT], 'max_redirects' => 0, 'timeout' => self::REQUEST_TIMEOUT_SECONDS]);
            $statusCode = $response->getStatusCode();
            if (\in_array($statusCode, self::LIMIT_STATUS_CODES, true)) {
                $retryAfterSeconds = $this->retryAfterSeconds($response);
                $this->blockFor($retryAfterSeconds);

                throw new ZkillboardUnavailableException(\sprintf('zKillboard answered %d', $statusCode), $retryAfterSeconds);
            }
            if (self::STATUS_OK !== $statusCode) {
                throw new ZkillboardUnavailableException(\sprintf('zKillboard answered %d', $statusCode), self::DEFAULT_RETRY_AFTER_SECONDS);
            }
            $content = $response->getContent();
        } catch (TransportExceptionInterface $exception) {
            throw new ZkillboardUnavailableException('zKillboard could not be reached', self::DEFAULT_RETRY_AFTER_SECONDS, $exception);
        }

        try {
            $payload = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \UnexpectedValueException('zKillboard answered something that is not JSON', 0, $exception);
        }
        if (!\is_array($payload)) {
            throw new \UnexpectedValueException('zKillboard answered something that is not an object');
        }

        return $payload;
    }

    private function retryAfterSeconds(ResponseInterface $response): int
    {
        $header = $response->getHeaders(false)['retry-after'][0] ?? null;

        return null !== $header && ctype_digit($header) ? min(self::MAXIMUM_RETRY_AFTER_SECONDS, (int) $header) : self::DEFAULT_RETRY_AFTER_SECONDS;
    }

    private function blockFor(int $retryAfterSeconds): void
    {
        $item = $this->cache->getItem(self::BLOCKED_UNTIL_CACHE_KEY);
        $item->set($this->clock->now()->getTimestamp() + $retryAfterSeconds)->expiresAfter($retryAfterSeconds);
        $this->cache->save($item);
    }

    /**
     * @param array<mixed> $payload
     *
     * @return list<SystemKillmail>
     */
    private function parseSystemKillmails(array $payload): array
    {
        if (!array_is_list($payload)) {
            throw new \UnexpectedValueException('zKillboard returned system killmails that are not a list');
        }

        $killmails = [];
        foreach ($payload as $entry) {
            if (!\is_array($entry)) {
                throw new \UnexpectedValueException('zKillboard returned a killmail that is not an object');
            }
            $killmails[] = new SystemKillmail(
                $this->killedAt($entry['killmail_time'] ?? null),
                $this->locationId($entry['zkb'] ?? null),
                $this->attackers($entry['attackers'] ?? null),
            );
        }

        return $killmails;
    }

    /**
     * @param array<mixed> $payload
     *
     * @return list<PilotKillmail>
     */
    private function parsePilotKillmails(array $payload, int $characterId, bool $pilotIsVictim): array
    {
        if (!array_is_list($payload)) {
            throw new \UnexpectedValueException('zKillboard returned pilot killmails that are not a list');
        }

        $killmails = [];
        foreach ($payload as $entry) {
            if (!\is_array($entry)) {
                throw new \UnexpectedValueException('zKillboard returned a killmail that is not an object');
            }
            $attackers = $this->attackers($entry['attackers'] ?? null);
            $victim = $entry['victim'] ?? null;
            if (!\is_array($victim)) {
                throw new \UnexpectedValueException('zKillboard returned a killmail without a "victim" object');
            }
            $killmails[] = new PilotKillmail(
                $this->killedAt($entry['killmail_time'] ?? null),
                \count($attackers),
                $pilotIsVictim ? self::integer($victim['ship_type_id'] ?? null, 'victim.ship_type_id') : $this->attackerShipTypeId($entry['attackers'], $characterId),
                $pilotIsVictim ? $this->highSlotTypeIds($victim['items'] ?? []) : [],
                $this->solo($entry['zkb'] ?? null),
                self::integer($entry['solar_system_id'] ?? null, 'solar_system_id'),
            );
        }

        return $killmails;
    }

    private function attackerShipTypeId(mixed $attackers, int $characterId): ?int
    {
        foreach ($attackers as $attacker) {
            if (($attacker['character_id'] ?? null) === $characterId && \array_key_exists('ship_type_id', $attacker)) {
                return self::integer($attacker['ship_type_id'], 'ship_type_id');
            }
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private function highSlotTypeIds(mixed $items): array
    {
        if (!\is_array($items) || !array_is_list($items)) {
            throw new \UnexpectedValueException('zKillboard returned a victim "items" that is not a list');
        }

        $typeIds = [];
        foreach ($items as $item) {
            if (!\is_array($item)) {
                throw new \UnexpectedValueException('zKillboard returned an item that is not an object');
            }
            $flag = self::integer($item['flag'] ?? null, 'item.flag');
            $typeId = self::integer($item['item_type_id'] ?? null, 'item_type_id');
            if (self::FIRST_HIGH_SLOT_FLAG <= $flag && $flag <= self::LAST_HIGH_SLOT_FLAG) {
                $typeIds[$typeId] = $typeId;
            }
        }

        return array_values($typeIds);
    }

    private function killedAt(mixed $killmailTime): int
    {
        if (!\is_string($killmailTime)) {
            throw new \UnexpectedValueException('zKillboard returned a killmail without a "killmail_time"');
        }
        try {
            return (new \DateTimeImmutable($killmailTime))->getTimestamp();
        } catch (\DateMalformedStringException $exception) {
            throw new \UnexpectedValueException('zKillboard returned a "killmail_time" that is not a date', 0, $exception);
        }
    }

    private function solo(mixed $zkb): bool
    {
        if (!\is_array($zkb) || !\is_bool($zkb['solo'] ?? null)) {
            throw new \UnexpectedValueException('zKillboard returned a killmail without a boolean "zkb.solo"');
        }

        return $zkb['solo'];
    }

    private function locationId(mixed $zkb): ?int
    {
        if (!\is_array($zkb)) {
            throw new \UnexpectedValueException('zKillboard returned a killmail without a "zkb" object');
        }
        if (!\array_key_exists('locationID', $zkb)) {
            return null;
        }

        return self::integer($zkb['locationID'], 'zkb.locationID');
    }

    /**
     * @return list<array{shipTypeId: ?int, weaponTypeId: ?int}>
     */
    private function attackers(mixed $attackers): array
    {
        if (!\is_array($attackers) || !array_is_list($attackers)) {
            throw new \UnexpectedValueException('zKillboard returned a killmail without an "attackers" list');
        }

        $parsed = [];
        foreach ($attackers as $attacker) {
            if (!\is_array($attacker)) {
                throw new \UnexpectedValueException('zKillboard returned an attacker that is not an object');
            }
            $parsed[] = [
                'shipTypeId' => \array_key_exists('ship_type_id', $attacker) ? self::integer($attacker['ship_type_id'], 'ship_type_id') : null,
                'weaponTypeId' => \array_key_exists('weapon_type_id', $attacker) ? self::integer($attacker['weapon_type_id'], 'weapon_type_id') : null,
            ];
        }

        return $parsed;
    }

    /**
     * @param array<mixed> $payload
     */
    private function parse(array $payload): ?PilotKillboardStats
    {
        $hasDestroyed = \array_key_exists('shipsDestroyed', $payload);
        $hasLost = \array_key_exists('shipsLost', $payload);
        $shipsDestroyed = $hasDestroyed ? self::integer($payload['shipsDestroyed'], 'shipsDestroyed') : null;
        $shipsLost = $hasLost ? self::integer($payload['shipsLost'], 'shipsLost') : null;
        if (null === $shipsDestroyed || null === $shipsLost || 0 === $shipsDestroyed + $shipsLost) {
            return null;
        }

        $topLists = $this->topLists($payload);

        return new PilotKillboardStats(
            shipsDestroyed: $shipsDestroyed,
            shipsLost: $shipsLost,
            recentKills: $this->recentKills($payload),
            topShips: $topLists['ships'],
            stargateKills: $topLists['stargateKills'],
            locationKills: $topLists['locationKills'],
        );
    }

    /**
     * @param array<mixed> $payload
     */
    private function recentKills(array $payload): int
    {
        $activePvp = $payload['activepvp'] ?? null;
        if (!\is_array($activePvp)) {
            throw new \UnexpectedValueException('zKillboard returned an "activepvp" that is not an object');
        }
        if (!\array_key_exists('kills', $activePvp)) {
            return self::RECENT_KILLS_WHEN_INACTIVE;
        }
        if (!\is_array($activePvp['kills'])) {
            throw new \UnexpectedValueException('zKillboard returned an "activepvp.kills" that is not an object');
        }

        return self::integer($activePvp['kills']['count'] ?? null, 'activepvp.kills.count');
    }

    /**
     * @param array<mixed> $payload
     *
     * @return array{ships: list<array{shipTypeId: int, shipName: string, groupId: int, groupName: string, kills: int}>, stargateKills: int, locationKills: int}
     */
    private function topLists(array $payload): array
    {
        $topLists = $payload['topLists'] ?? null;
        if (!\is_array($topLists)) {
            throw new \UnexpectedValueException('zKillboard returned "topLists" that is not a list');
        }

        $ships = [];
        $stargateKills = 0;
        $locationKills = 0;
        foreach ($topLists as $list) {
            if (!\is_array($list) || !isset($list['type']) || !\is_string($list['type'])) {
                throw new \UnexpectedValueException('zKillboard returned a "topLists" entry without a type');
            }
            if (self::SHIP_LIST_TYPE !== $list['type'] && self::LOCATION_LIST_TYPE !== $list['type']) {
                continue;
            }
            $values = $list['values'] ?? null;
            if (!\is_array($values)) {
                throw new \UnexpectedValueException(\sprintf('zKillboard returned a "%s" list without values', $list['type']));
            }
            foreach ($values as $value) {
                if (!\is_array($value)) {
                    throw new \UnexpectedValueException(\sprintf('zKillboard returned a "%s" value that is not an object', $list['type']));
                }
                if (self::SHIP_LIST_TYPE === $list['type']) {
                    $ships[] = [
                        'shipTypeId' => self::integer($value['shipTypeID'] ?? null, 'shipTypeID'),
                        'shipName' => self::string($value['shipName'] ?? null, 'shipName'),
                        'groupId' => self::integer($value['groupID'] ?? null, 'groupID'),
                        'groupName' => self::string($value['groupName'] ?? null, 'groupName'),
                        'kills' => self::integer($value['kills'] ?? null, 'kills'),
                    ];

                    continue;
                }
                $kills = self::integer($value['kills'] ?? null, 'kills');
                $locationKills += $kills;
                if (str_starts_with(self::string($value['locationName'] ?? null, 'locationName'), self::STARGATE_LOCATION_PREFIX)) {
                    $stargateKills += $kills;
                }
            }
        }

        return ['ships' => $ships, 'stargateKills' => $stargateKills, 'locationKills' => $locationKills];
    }

    private static function integer(mixed $value, string $field): int
    {
        if (!\is_int($value)) {
            throw new \UnexpectedValueException(\sprintf('zKillboard returned a "%s" that is not an integer', $field));
        }

        return $value;
    }

    private static function string(mixed $value, string $field): string
    {
        if (!\is_string($value)) {
            throw new \UnexpectedValueException(\sprintf('zKillboard returned a "%s" that is not a string', $field));
        }

        return $value;
    }

    private static function cacheKey(int $characterId): string
    {
        return self::CACHE_KEY_PREFIX.$characterId;
    }
}
