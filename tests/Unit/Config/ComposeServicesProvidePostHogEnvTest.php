<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

#[CoversNothing]
final class ComposeServicesProvidePostHogEnvTest extends TestCase
{
    private const string PRODUCTION_COMPOSE = __DIR__ . '/../../../docker-compose.prod.yml';

    /**
     * @return iterable<string, array{string}>
     */
    public static function phpServices(): iterable
    {
        yield 'app' => ['app'];
        yield 'worker' => ['worker'];
        yield 'worker-on-demand' => ['worker-on-demand'];
    }

    #[DataProvider('phpServices')]
    public function testProductionPassesThePostHogDeletionVariablesToTheService(string $service): void
    {
        $compose = Yaml::parseFile(self::PRODUCTION_COMPOSE);
        self::assertIsArray($compose);
        $environment = $compose['services'][$service]['environment'];

        self::assertContains('POSTHOG_PERSONAL_API_KEY=${POSTHOG_PERSONAL_API_KEY:-}', $environment);
        self::assertContains('POSTHOG_PROJECT_ID=${POSTHOG_PROJECT_ID:-}', $environment);
    }
}
