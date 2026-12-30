<?php

declare(strict_types=1);

namespace App\Service\Profiler;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Profiler\FileProfilerStorage;

class ExpiringProfilerStorage extends FileProfilerStorage
{
    private const int INDEX_COLUMN_COUNT = 7;
    private const int INDEX_TOKEN_COLUMN = 0;
    private const int INDEX_TIME_COLUMN = 4;
    private const string TOKEN_PATTERN = '/^[a-zA-Z0-9_-]++$/D';
    private const string OFFSET_FILE_SUFFIX = '.offset';

    public function __construct(string $dsn, private readonly ClockInterface $clock)
    {
        parent::__construct($dsn);
    }

    public function purgeOlderThan(int $maxAgeSeconds): void
    {
        $indexFile = $this->getIndexFilename();
        if (!is_file($indexFile)) {
            return;
        }

        $handle = fopen($indexFile, 'r');
        if (false === $handle) {
            throw new \RuntimeException(\sprintf('Unable to read the profiler index (%s).', $indexFile));
        }

        $offset = $this->purgedOffset($indexFile, (int) filesize($indexFile));
        fseek($handle, $offset);
        $oldestKept = $this->clock->now()->getTimestamp() - $maxAgeSeconds;

        while (false !== ($line = fgets($handle))) {
            $values = str_getcsv($line, ',', '"', '\\');
            if (self::INDEX_COLUMN_COUNT <= \count($values)) {
                if (\intval($values[self::INDEX_TIME_COLUMN]) >= $oldestKept) {
                    break;
                }

                $this->deleteProfileFile(\strval($values[self::INDEX_TOKEN_COLUMN]));
            }

            $offset += \strlen($line);
        }
        fclose($handle);

        file_put_contents($indexFile.self::OFFSET_FILE_SUFFIX, $offset);
    }

    private function purgedOffset(string $indexFile, int $indexSize): int
    {
        $offsetFile = $indexFile.self::OFFSET_FILE_SUFFIX;
        $offset = is_file($offsetFile) ? \intval(file_get_contents($offsetFile)) : 0;

        return $offset > $indexSize ? 0 : $offset;
    }

    private function deleteProfileFile(string $token): void
    {
        if (1 !== preg_match(self::TOKEN_PATTERN, $token)) {
            return;
        }

        $file = $this->getFilename($token);
        if (is_file($file)) {
            unlink($file);
        }
    }
}
