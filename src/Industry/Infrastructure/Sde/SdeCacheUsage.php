<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;

final class SdeCacheUsage
{
    private const string HITS_COUNTER = 'hits';
    private const string MISSES_COUNTER = 'misses';

    private int $pendingHits = 0;
    private int $pendingMisses = 0;

    public function __construct(private readonly ApcuAccess $apcu)
    {
    }

    public function recordHit(): void
    {
        ++$this->pendingHits;
    }

    public function recordMiss(): void
    {
        ++$this->pendingMisses;
    }

    public function hits(): int
    {
        return $this->count(self::HITS_COUNTER);
    }

    public function misses(): int
    {
        return $this->count(self::MISSES_COUNTER);
    }

    #[AsEventListener(event: KernelEvents::TERMINATE)]
    public function flush(): void
    {
        $this->add(self::HITS_COUNTER, $this->pendingHits);
        $this->add(self::MISSES_COUNTER, $this->pendingMisses);
        $this->pendingHits = 0;
        $this->pendingMisses = 0;
    }

    private function add(string $counter, int $reads): void
    {
        if ($reads > 0) {
            $this->apcu->incrementCounter($counter, $reads);
        }
    }

    private function count(string $counter): int
    {
        $reads = $this->apcu->fetchCounter($counter);

        return null === $reads ? 0 : $reads;
    }
}
