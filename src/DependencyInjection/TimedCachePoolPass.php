<?php

declare(strict_types=1);

namespace App\DependencyInjection;

use App\Service\Timing\CachePoolTimings;
use App\Service\Timing\TimedCachePool;
use App\Service\Timing\TimedTagAwareCachePool;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Adapter\RedisTagAwareAdapter;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

final class TimedCachePoolPass implements CompilerPassInterface
{
    private const string POOL_TAG = 'cache.pool';
    private const string INNER_SUFFIX = '.timing_inner';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(CachePoolTimings::class)) {
            return;
        }

        $timed = [];
        foreach (array_keys($container->findTaggedServiceIds(self::POOL_TAG)) as $id) {
            $definition = $container->getDefinition($id);
            $wrapperClass = $this->wrapperClassFor($definition);
            if ($definition->isAbstract() || $wrapperClass === null) {
                continue;
            }

            $this->wrap($container, $id, $definition, $wrapperClass);
            $timed[] = new Reference($id, ContainerBuilder::IGNORE_ON_UNINITIALIZED_REFERENCE);
        }

        $container->getDefinition(CachePoolTimings::class)->replaceArgument(0, new IteratorArgument($timed));
    }

    /**
     * @return class-string|null
     */
    private function wrapperClassFor(Definition $definition): ?string
    {
        $class = $definition->getClass();
        if ($class === null) {
            return null;
        }
        if (is_a($class, RedisTagAwareAdapter::class, true)) {
            return TimedTagAwareCachePool::class;
        }

        return is_a($class, RedisAdapter::class, true) ? TimedCachePool::class : null;
    }

    private function wrap(ContainerBuilder $container, string $id, Definition $pool, string $wrapperClass): void
    {
        $innerId = $id.self::INNER_SUFFIX;
        $wrapper = new Definition($wrapperClass, [new Reference($innerId)]);
        $wrapper->setTags($pool->getTags());
        $wrapper->setPublic($pool->isPublic());

        $pool->setTags(array_intersect_key($pool->getTags(), ['kernel.reset' => true]));
        $pool->setPublic(false);

        $container->setDefinition($innerId, $pool);
        $container->setDefinition($id, $wrapper);
    }
}
