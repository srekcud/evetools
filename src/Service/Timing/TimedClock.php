<?php

declare(strict_types=1);

namespace App\Service\Timing;

use Symfony\Component\Clock\ClockInterface;

final class TimedClock implements ClockInterface
{
    private const int MILLISECONDS_PER_SECOND = 1000;

    public function __construct(
        private ClockInterface $inner,
        private readonly RequestTiming $timing,
    ) {
    }

    public function now(): \DateTimeImmutable
    {
        return $this->inner->now();
    }

    public function sleep(float|int $seconds): void
    {
        $this->inner->sleep($seconds);
        $this->timing->recordEsiTime($seconds * self::MILLISECONDS_PER_SECOND);
    }

    public function withTimeZone(\DateTimeZone|string $timezone): static
    {
        $clone = clone $this;
        $clone->inner = $this->inner->withTimeZone($timezone);

        return $clone;
    }
}
