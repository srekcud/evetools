<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

#[CoversNothing]
#[Group('issue-2076')]
final class PostgresStatementStatisticsComposeTest extends TestCase
{
    private const string PRODUCTION_COMPOSE = __DIR__ . '/../../../docker-compose.prod.yml';
    private const string STATEMENT_STATISTICS_LIBRARY = 'pg_stat_statements';

    public function testProductionPostgresPreloadsTheStatementStatisticsLibrary(): void
    {
        self::assertSame(self::STATEMENT_STATISTICS_LIBRARY, $this->settings()['shared_preload_libraries'] ?? null);
    }

    public function testProductionPostgresKeepsItsMemoryAndConnectionSettings(): void
    {
        $settings = $this->settings();

        self::assertSame('640MB', $settings['shared_buffers'] ?? null);
        self::assertSame('1920MB', $settings['effective_cache_size'] ?? null);
        self::assertSame('16MB', $settings['work_mem'] ?? null);
        self::assertSame('128MB', $settings['maintenance_work_mem'] ?? null);
        self::assertSame('40', $settings['max_connections'] ?? null);
    }

    public function testProductionPostgresCommandStartsTheServer(): void
    {
        self::assertSame('postgres', $this->command()[0] ?? null);
    }

    /**
     * @return list<string>
     */
    private function command(): array
    {
        $compose = Yaml::parseFile(self::PRODUCTION_COMPOSE);

        return $compose['services']['postgres']['command'];
    }

    /**
     * @return array<string, string>
     */
    private function settings(): array
    {
        $command = $this->command();
        $settings = [];
        foreach ($command as $index => $argument) {
            if ($argument === '-c' && isset($command[$index + 1])) {
                [$name, $value] = explode('=', $command[$index + 1], 2);
                $settings[$name] = $value;
            }
        }

        return $settings;
    }
}
