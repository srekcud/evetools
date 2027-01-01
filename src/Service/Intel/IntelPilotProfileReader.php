<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Exception\EsiApiException;
use App\Service\ESI\EsiClient;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;

final readonly class IntelPilotProfileReader
{
    public const int CORPORATION_WINDOW_DAYS = 90;

    private const string CHARACTER_ENDPOINT = '/characters/%d/';
    private const string HISTORY_ENDPOINT = '/characters/%d/corporationhistory/';
    private const string CHARACTER_CACHE_KEY_PATTERN = 'intel_pilot_profile_%d';
    private const string HISTORY_CACHE_KEY_PATTERN = 'intel_pilot_corporations_%d';
    private const int CACHE_LIFETIME_SECONDS = 86400;
    private const array PROPAGATED_STATUS_CODES = [420, 429];

    public function __construct(
        private EsiClient $esiClient,
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array{ageDays: ?int, securityStatus: ?float, recentCorporationCount: ?int}
     */
    public function read(int $characterId): array
    {
        $character = $this->character($characterId);
        $now = $this->clock->now();

        return [
            'ageDays' => null === $character || null === $character['birthday'] ? null : self::ageDays($character['birthday'], $now),
            'securityStatus' => null === $character ? null : $character['securityStatus'],
            'recentCorporationCount' => $this->recentCorporationCount($this->startDates($characterId), $now),
        ];
    }

    /**
     * @return array{birthday: ?string, securityStatus: ?float}|null
     */
    private function character(int $characterId): ?array
    {
        return $this->cached(\sprintf(self::CHARACTER_CACHE_KEY_PATTERN, $characterId), function () use ($characterId): ?array {
            $response = $this->fetch(\sprintf(self::CHARACTER_ENDPOINT, $characterId));
            if (null === $response) {
                return null;
            }

            return [
                'birthday' => isset($response['birthday']) && \is_string($response['birthday']) ? $response['birthday'] : null,
                'securityStatus' => isset($response['security_status']) && \is_numeric($response['security_status']) ? (float) $response['security_status'] : null,
            ];
        });
    }

    /**
     * @return list<string>|null
     */
    private function startDates(int $characterId): ?array
    {
        return $this->cached(\sprintf(self::HISTORY_CACHE_KEY_PATTERN, $characterId), function () use ($characterId): ?array {
            $response = $this->fetch(\sprintf(self::HISTORY_ENDPOINT, $characterId));
            if (null === $response) {
                return null;
            }

            $startDates = [];
            foreach ($response as $entry) {
                if (!\is_array($entry) || !isset($entry['start_date']) || !\is_string($entry['start_date'])) {
                    return null;
                }
                $startDates[] = $entry['start_date'];
            }

            return $startDates;
        });
    }

    /**
     * @template T of array<mixed>
     *
     * @param callable(): (T|null) $load
     *
     * @return T|null
     */
    private function cached(string $key, callable $load): ?array
    {
        $item = $this->cache->getItem($key);
        if ($item->isHit()) {
            return $item->get();
        }

        $value = $load();
        if (null !== $value) {
            $item->set($value)->expiresAfter(self::CACHE_LIFETIME_SECONDS);
            $this->cache->save($item);
        }

        return $value;
    }

    /**
     * @return array<mixed>|null
     */
    private function fetch(string $endpoint): ?array
    {
        try {
            return $this->esiClient->get($endpoint);
        } catch (EsiApiException $exception) {
            if (\in_array($exception->statusCode, self::PROPAGATED_STATUS_CODES, true)) {
                throw $exception;
            }

            return null;
        }
    }

    private static function ageDays(string $birthday, \DateTimeImmutable $now): ?int
    {
        $born = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $birthday);
        if (false === $born || $born > $now) {
            return null;
        }

        return (int) $born->diff($now)->days;
    }

    /**
     * @param list<string>|null $startDates
     */
    private function recentCorporationCount(?array $startDates, \DateTimeImmutable $now): ?int
    {
        if (null === $startDates || [] === $startDates) {
            return null;
        }

        $starts = [];
        foreach ($startDates as $startDate) {
            $start = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $startDate);
            if (false === $start) {
                return null;
            }
            $starts[] = $start;
        }
        rsort($starts);

        $windowStart = $now->modify(\sprintf('-%d days', self::CORPORATION_WINDOW_DAYS));
        $count = 0;
        $membershipEnd = $now;
        foreach ($starts as $start) {
            if ($membershipEnd >= $windowStart) {
                ++$count;
            }
            $membershipEnd = $start;
        }

        return $count;
    }
}
