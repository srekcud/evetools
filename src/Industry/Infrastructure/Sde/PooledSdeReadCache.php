<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

use App\Repository\SdeBuildStateRepository;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\Service\ResetInterface;

final class PooledSdeReadCache implements SdeReadCache, ResetInterface
{
    private bool $prefixResolved = false;
    private ?string $prefix = null;

    public function __construct(
        private readonly CacheItemPoolInterface $pool,
        private readonly SdeBuildStateRepository $buildState,
        private readonly string $containerFile,
        private readonly SdeCacheUsage $usage,
    ) {
    }

    public function reset(): void
    {
        $this->prefixResolved = false;
        $this->prefix = null;
    }

    public function remember(string $key, \Closure $load): mixed
    {
        $prefix = $this->prefix();
        if (null === $prefix) {
            return $load();
        }

        $item = $this->pool->getItem($prefix.hash('xxh3', $key));
        if ($item->isHit()) {
            $this->usage->recordHit();

            return $item->get();
        }

        $value = $load();
        $this->pool->save($item->set($value));
        $this->usage->recordMiss();

        return $value;
    }

    private function prefix(): ?string
    {
        if (!$this->prefixResolved) {
            $this->prefix = $this->resolvePrefix();
            $this->prefixResolved = true;
        }

        return $this->prefix;
    }

    private function resolvePrefix(): ?string
    {
        $importedBuild = $this->buildState->importedBuildNumber();
        $codeVersion = is_file($this->containerFile) ? filemtime($this->containerFile) : false;
        if (null === $importedBuild || false === $codeVersion) {
            return null;
        }

        return \sprintf('sde%d_%d_', $importedBuild, $codeVersion);
    }
}
