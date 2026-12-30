<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
#[Group('issue-2048')]
final class ProductionImageDeprecationsTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../../..';
    private const string VARIABLE = 'DOCTRINE_DEPRECATIONS';
    private const string DISABLED_VALUE = 'disabled';
    private const array TRACKING_VALUES = ['trigger', 'track'];

    public function testTheProductionImageDisablesDoctrineDeprecations(): void
    {
        self::assertSame(self::DISABLED_VALUE, $this->environmentOf('Dockerfile')[self::VARIABLE] ?? null);
    }

    public function testTheDisabledValueIsNeitherTrackingNorTriggering(): void
    {
        self::assertNotContains(self::DISABLED_VALUE, self::TRACKING_VALUES);
    }

    public function testTheProductionImageStillSetsTheProductionEnvironment(): void
    {
        self::assertSame('prod', $this->environmentOf('Dockerfile')['APP_ENV'] ?? null);
    }

    public function testTheDevelopmentImageKeepsDoctrineDeprecationsEnabled(): void
    {
        self::assertArrayNotHasKey(self::VARIABLE, $this->environmentOf('Dockerfile.dev'));
        self::assertArrayNotHasKey(self::VARIABLE, $this->environmentOf('Dockerfile.base'));
    }

    /** @return array<string, string> */
    private function environmentOf(string $dockerfile): array
    {
        $environment = [];
        foreach (file(self::PROJECT_DIR . '/' . $dockerfile, FILE_IGNORE_NEW_LINES) as $line) {
            if (1 === preg_match('/^ENV\s+(\w+)=(\S+)\s*$/', $line, $matches)) {
                $environment[$matches[1]] = $matches[2];
            }
        }

        return $environment;
    }
}
