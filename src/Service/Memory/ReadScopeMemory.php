<?php

declare(strict_types=1);

namespace App\Service\Memory;

use App\Repository\ReadMemory;
use Symfony\Contracts\Service\ResetInterface;

final class ReadScopeMemory implements ReadMemory, ResetInterface
{
    private int $depth = 0;

    /** @var array<string, array<string|int, mixed>> */
    private array $remembered = [];

    public function within(\Closure $read): mixed
    {
        ++$this->depth;

        try {
            return $read();
        } finally {
            $this->depth = max(0, $this->depth - 1);
            if (0 === $this->depth) {
                $this->remembered = [];
            }
        }
    }

    public function remember(string $namespace, string|int $key, \Closure $compute): mixed
    {
        if ($this->depth < 1) {
            return $compute();
        }

        if (isset($this->remembered[$namespace]) && array_key_exists($key, $this->remembered[$namespace])) {
            return $this->remembered[$namespace][$key];
        }

        $value = $compute();
        $this->remembered[$namespace][$key] = $value;

        return $value;
    }

    public function reset(): void
    {
        $this->depth = 0;
        $this->remembered = [];
    }
}
