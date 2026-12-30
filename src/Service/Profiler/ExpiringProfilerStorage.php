<?php

declare(strict_types=1);

namespace App\Service\Profiler;

use Symfony\Component\HttpKernel\Profiler\FileProfilerStorage;

class ExpiringProfilerStorage extends FileProfilerStorage
{
    private const int INDEX_COLUMN_COUNT = 7;
    private const int INDEX_TOKEN_COLUMN = 0;
    private const int INDEX_TIME_COLUMN = 4;
    private const string TOKEN_PATTERN = '/^[a-zA-Z0-9_-]++$/D';

    public function purgeOlderThan(int $maxAgeSeconds): void
    {
        $indexFile = $this->getIndexFilename();
        if (!is_file($indexFile)) {
            return;
        }

        $oldestKept = time() - $maxAgeSeconds;
        $keptLines = [];
        $handle = fopen($indexFile, 'r');
        if (false === $handle) {
            throw new \RuntimeException(\sprintf('Unable to read the profiler index (%s).', $indexFile));
        }

        while (false !== ($line = fgets($handle))) {
            $values = str_getcsv($line, ',', '"', '\\');
            if (self::INDEX_COLUMN_COUNT > \count($values)) {
                continue;
            }

            if ((int) $values[self::INDEX_TIME_COLUMN] >= $oldestKept) {
                $keptLines[] = $line;
                continue;
            }

            $this->deleteProfileFile($values[self::INDEX_TOKEN_COLUMN]);
        }
        fclose($handle);

        $this->rewriteIndex($indexFile, ...$keptLines);
    }

    private function deleteProfileFile(?string $token): void
    {
        if (null === $token || 1 !== preg_match(self::TOKEN_PATTERN, $token)) {
            return;
        }

        $file = $this->getFilename($token);
        if (is_file($file)) {
            unlink($file);
        }
    }

    private function rewriteIndex(string $indexFile, string ...$keptLines): void
    {
        $temporaryFile = $indexFile.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (false === file_put_contents($temporaryFile, implode('', $keptLines))) {
            throw new \RuntimeException(\sprintf('Unable to rewrite the profiler index (%s).', $indexFile));
        }

        rename($temporaryFile, $indexFile);
        if (is_file($indexFile.'.offset')) {
            unlink($indexFile.'.offset');
        }
    }
}
