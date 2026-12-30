<?php

declare(strict_types=1);

namespace App\Tests\Unit\DependencyInjection;

use App\DependencyInjection\TimedCachePoolPass;
use App\Service\Timing\CachePoolTimings;
use App\Service\Timing\RequestTiming;
use App\Service\Timing\TimedCachePool;
use App\Service\Timing\TimedTagAwareCachePool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Adapter\RedisTagAwareAdapter;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(TimedCachePoolPass::class)]
#[Group('issue-2043')]
final class TimedCachePoolPassTest extends TestCase
{
    public function testARedisPoolIsWrappedByATimedPool(): void
    {
        $container = $this->containerWith(['structure_market.cache' => RedisAdapter::class]);

        (new TimedCachePoolPass())->process($container);

        $wrapper = $container->getDefinition('structure_market.cache');
        self::assertSame(TimedCachePool::class, $wrapper->getClass());
        self::assertEquals(new Reference('structure_market.cache.timing_inner'), $wrapper->getArgument(0));
        self::assertSame(RedisAdapter::class, $container->getDefinition('structure_market.cache.timing_inner')->getClass());
        self::assertSame(['cache.pool' => [[]]], $wrapper->getTags());
    }

    public function testARedisTagAwarePoolIsWrappedByATimedTagAwarePool(): void
    {
        $container = $this->containerWith(['esi.cache' => RedisTagAwareAdapter::class]);

        (new TimedCachePoolPass())->process($container);

        self::assertSame(TimedTagAwareCachePool::class, $container->getDefinition('esi.cache')->getClass());
    }

    public function testAPoolThatDoesNotGoThroughRedisIsLeftAlone(): void
    {
        $container = $this->containerWith(['sde.cache' => ArrayAdapter::class]);

        (new TimedCachePoolPass())->process($container);

        self::assertSame(ArrayAdapter::class, $container->getDefinition('sde.cache')->getClass());
        self::assertFalse($container->hasDefinition('sde.cache.timing_inner'));
    }

    public function testTheCollectorReceivesEveryTimedPoolWithoutInstantiatingThem(): void
    {
        $container = $this->containerWith([
            'structure_market.cache' => RedisAdapter::class,
            'esi.cache' => RedisTagAwareAdapter::class,
            'sde.cache' => ArrayAdapter::class,
        ]);

        (new TimedCachePoolPass())->process($container);

        $pools = $container->getDefinition(CachePoolTimings::class)->getArgument(0);
        self::assertInstanceOf(IteratorArgument::class, $pools);
        self::assertEquals([
            new Reference('structure_market.cache', ContainerBuilder::IGNORE_ON_UNINITIALIZED_REFERENCE),
            new Reference('esi.cache', ContainerBuilder::IGNORE_ON_UNINITIALIZED_REFERENCE),
        ], $pools->getValues());
    }

    public function testWithoutTheCollectorNothingIsWrapped(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('structure_market.cache', $this->pool(RedisAdapter::class));

        (new TimedCachePoolPass())->process($container);

        self::assertSame(RedisAdapter::class, $container->getDefinition('structure_market.cache')->getClass());
    }

    /**
     * @param array<string, class-string> $pools
     */
    private function containerWith(array $pools): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition(CachePoolTimings::class, new Definition(CachePoolTimings::class, [new IteratorArgument([]), new Reference(RequestTiming::class)]));
        foreach ($pools as $id => $class) {
            $container->setDefinition($id, $this->pool($class));
        }

        return $container;
    }

    private function pool(string $class): Definition
    {
        return (new Definition($class))->addTag('cache.pool');
    }
}
