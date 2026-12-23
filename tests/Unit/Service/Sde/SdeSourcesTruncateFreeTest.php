<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Sde;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('issue-1555')]
final class SdeSourcesTruncateFreeTest extends TestCase
{
    public function testNoSdeImportSourceTruncatesATable(): void
    {
        $sources = glob(dirname(__DIR__, 4) . '/src/Service/Sde/*.php');
        self::assertNotEmpty($sources);

        $offendingLines = [];
        foreach ($sources as $source) {
            foreach (file($source) ?: [] as $lineNumber => $line) {
                if (stripos($line, 'truncate') !== false) {
                    $offendingLines[] = basename($source) . ':' . ($lineNumber + 1);
                }
            }
        }

        self::assertSame([], $offendingLines);
    }
}
