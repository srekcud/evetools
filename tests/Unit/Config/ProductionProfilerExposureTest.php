<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\Yaml\Yaml;

#[CoversNothing]
#[Group('issue-2059')]
final class ProductionProfilerExposureTest extends TestCase
{
    private const string ROOT = __DIR__.'/../../..';
    private const string PROFILER_PACKAGE = 'symfony/web-profiler-bundle';
    private const string STOPWATCH_PACKAGE = 'symfony/stopwatch';
    private const string LOOPBACK_PROFILER_PORT = '127.0.0.1:9180:80';

    public function testTheProxyDoesNotRelayTheProfilerRoutes(): void
    {
        $caddyfile = (string) file_get_contents(self::ROOT.'/proxy/Caddyfile');

        self::assertStringNotContainsString('_profiler', $caddyfile);
        self::assertStringNotContainsString('_wdt', $caddyfile);
    }

    public function testTheAppPublishesItsHttpPortOnTheLoopbackOnly(): void
    {
        $compose = Yaml::parseFile(self::ROOT.'/docker-compose.prod.yml');

        self::assertSame([self::LOOPBACK_PROFILER_PORT], $compose['services']['app']['ports']);
    }

    public function testNoOtherProductionServicePublishesAnAppPort(): void
    {
        $compose = Yaml::parseFile(self::ROOT.'/docker-compose.prod.yml');

        self::assertArrayNotHasKey('ports', $compose['services']['worker']);
    }

    public function testTheProfilerPackagesAreInstalledWithoutDevDependencies(): void
    {
        $composer = json_decode((string) file_get_contents(self::ROOT.'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertArrayHasKey(self::PROFILER_PACKAGE, $composer['require']);
        self::assertArrayHasKey(self::STOPWATCH_PACKAGE, $composer['require']);
        self::assertArrayNotHasKey(self::PROFILER_PACKAGE, $composer['require-dev']);
        self::assertArrayNotHasKey(self::STOPWATCH_PACKAGE, $composer['require-dev']);
    }

    public function testTheLockFileInstallsTheProfilerBundleWithoutDevDependencies(): void
    {
        $lock = json_decode((string) file_get_contents(self::ROOT.'/composer.lock'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertContains(self::PROFILER_PACKAGE, array_column($lock['packages'], 'name'));
        self::assertNotContains(self::PROFILER_PACKAGE, array_column($lock['packages-dev'], 'name'));
    }

    public function testTheProfilerBundleIsRegisteredInProduction(): void
    {
        $bundles = require self::ROOT.'/config/bundles.php';

        self::assertTrue($bundles[WebProfilerBundle::class]['all'] ?? false);
    }

    public function testNothingIsCollectedByDefault(): void
    {
        $framework = Yaml::parseFile(self::ROOT.'/config/packages/framework.yaml')['framework'];

        self::assertTrue($framework['profiler']['enabled']);
        self::assertFalse($framework['profiler']['collect']);
        self::assertArrayNotHasKey('collect_parameter', $framework['profiler']);
    }

    public function testTheWebDebugToolbarIsOff(): void
    {
        $webProfiler = Yaml::parseFile(self::ROOT.'/config/packages/web_profiler.yaml')['web_profiler'];

        self::assertFalse($webProfiler['toolbar']);
    }
}
