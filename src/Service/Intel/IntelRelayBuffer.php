<?php

declare(strict_types=1);

namespace App\Service\Intel;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;

final readonly class IntelRelayBuffer
{
    public const int LIFETIME_SECONDS = 1800;

    private const int MAXIMUM_REPORTS = 200;
    private const int MILLISECONDS_PER_SECOND = 1000;
    private const string CACHE_KEY_FORMAT = 'intel_relay_corp_%d';

    public function __construct(#[Target] private CacheItemPoolInterface $intelRelayCache)
    {
    }

    /**
     * @param list<array<string, mixed>> $reports
     */
    public function add(int $corporationId, array $reports, int $nowMs): void
    {
        $item = $this->intelRelayCache->getItem(self::cacheKey($corporationId));
        /** @var list<array<string, mixed>> $stored */
        $stored = $item->isHit() ? $item->get() : [];

        $item->set(self::retain([...$reports, ...$stored], $nowMs));
        $this->intelRelayCache->save($item);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $corporationId, int $nowMs): array
    {
        $item = $this->intelRelayCache->getItem(self::cacheKey($corporationId));

        /** @var list<array<string, mixed>> $stored */
        $stored = $item->isHit() ? $item->get() : [];

        return self::retain($stored, $nowMs);
    }

    /**
     * @param list<array<string, mixed>> $reports
     *
     * @return list<array<string, mixed>>
     */
    private static function retain(array $reports, int $nowMs): array
    {
        $oldestKeptMs = $nowMs - self::LIFETIME_SECONDS * self::MILLISECONDS_PER_SECOND;
        $fresh = array_values(array_filter(
            $reports,
            static fn (array $report): bool => $report['at'] >= $oldestKeptMs,
        ));
        usort($fresh, static fn (array $first, array $second): int => $second['at'] <=> $first['at']);

        return \array_slice($fresh, 0, self::MAXIMUM_REPORTS);
    }

    private static function cacheKey(int $corporationId): string
    {
        return \sprintf(self::CACHE_KEY_FORMAT, $corporationId);
    }
}
