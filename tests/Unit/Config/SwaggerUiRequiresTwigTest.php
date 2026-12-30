<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Yaml\Yaml;

#[CoversNothing]
#[Group('issue-2075')]
final class SwaggerUiRequiresTwigTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../../..';

    /** @return iterable<string, array{string}> */
    public static function environments(): iterable
    {
        yield 'prod' => ['prod'];
        yield 'dev' => ['dev'];
        yield 'test' => ['test'];
    }

    #[DataProvider('environments')]
    public function testSwaggerUiIsOnlyEnabledWhereTwigIsRegistered(string $environment): void
    {
        self::assertTrue($this->twigIsRegistered($environment) || !$this->swaggerUiEnabled($environment));
    }

    private function twigIsRegistered(string $environment): bool
    {
        $bundles = require self::PROJECT_DIR . '/config/bundles.php';

        return ($bundles[TwigBundle::class][$environment] ?? $bundles[TwigBundle::class]['all'] ?? false) === true;
    }

    private function swaggerUiEnabled(string $environment): bool
    {
        $configuration = Yaml::parseFile(self::PROJECT_DIR . '/config/packages/api_platform.yaml');
        $base = $configuration['api_platform']['enable_swagger_ui'] ?? true;

        return $configuration['when@' . $environment]['api_platform']['enable_swagger_ui'] ?? $base;
    }
}
