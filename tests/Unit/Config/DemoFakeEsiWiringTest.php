<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use App\Kernel;
use App\Service\Demo\FakeEsi\FakeEsiHttpClient;
use App\Service\ESI\EsiClient;
use App\Service\Timing\TimedHttpClient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;

#[Group('issue-1912')]
final class DemoFakeEsiWiringTest extends TestCase
{
    private const string SWITCH_VARIABLE = 'DEMO_FAKE_ESI';

    private string $buildDirectory;

    /** @var array<string, mixed> */
    private array $serverBackup;

    protected function setUp(): void
    {
        $this->buildDirectory = sys_get_temp_dir() . '/demo-fake-esi-' . bin2hex(random_bytes(6));
        $this->serverBackup = $_SERVER;
        $_SERVER[self::SWITCH_VARIABLE] = '1';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        (new Filesystem())->remove($this->buildDirectory);
    }

    public function testTheProductionContainerGivesEsiClientTheRealTransport(): void
    {
        self::assertSame(TimedHttpClient::class, $this->esiTransportClass('prod'));
    }

    public function testTheDevContainerGivesEsiClientTheFakeTransport(): void
    {
        self::assertSame(FakeEsiHttpClient::class, $this->esiTransportClass('dev'));
    }

    private function esiTransportClass(string $environment): ?string
    {
        $kernel = new DemoWiringKernel($environment, false);
        $kernel->temporaryDirectory = $this->buildDirectory;

        return $kernel->esiTransportClass();
    }
}

final class DemoWiringKernel extends Kernel
{
    public string $temporaryDirectory;

    public function getCacheDir(): string
    {
        return $this->temporaryDirectory . '/cache';
    }

    public function getBuildDir(): string
    {
        return $this->temporaryDirectory . '/build';
    }

    public function getLogDir(): string
    {
        return $this->temporaryDirectory . '/log';
    }

    public function esiTransportClass(): ?string
    {
        $this->initializeBundles();
        $container = $this->buildContainer();
        $probe = new class () implements CompilerPassInterface {
            public ?string $transportClass = null;

            public function process(ContainerBuilder $container): void
            {
                $reference = $container->getDefinition(EsiClient::class)->getArgument(0);
                $this->transportClass = $container->findDefinition((string) $reference)->getClass();
            }
        };
        $container->addCompilerPass($probe, PassConfig::TYPE_BEFORE_REMOVING);
        $container->compile();

        return $probe->transportClass;
    }
}
