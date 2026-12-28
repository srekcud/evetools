<?php

declare(strict_types=1);

namespace App\Service\Timing;

final class Stopwatch
{
    private const int NANOSECONDS_PER_MILLISECOND = 1_000_000;

    /**
     * @template T
     *
     * @param \Closure(): T        $operation
     * @param \Closure(float): void $record
     *
     * @return T
     */
    public static function measure(\Closure $operation, \Closure $record): mixed
    {
        $startedAt = hrtime(true);
        try {
            return $operation();
        } finally {
            $record(self::millisecondsSince($startedAt));
        }
    }

    public static function millisecondsSince(int $startedAt): float
    {
        return (hrtime(true) - $startedAt) / self::NANOSECONDS_PER_MILLISECOND;
    }
}
