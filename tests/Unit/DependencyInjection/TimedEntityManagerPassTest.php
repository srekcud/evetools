<?php

declare(strict_types=1);

namespace App\Tests\Unit\DependencyInjection;

use App\DependencyInjection\TimedEntityManagerPass;
use App\Doctrine\Timing\TimedEntityManager;
use App\Service\Timing\RequestTiming;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(TimedEntityManagerPass::class)]
#[Group('issue-2043')]
final class TimedEntityManagerPassTest extends TestCase
{
    public function testEveryEntityManagerBecomesATimedOneWithTheRequestTiming(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('doctrine.orm.default_entity_manager', new Definition(EntityManager::class, ['connection', 'configuration', 'events']));
        $container->setDefinition('doctrine.orm.other_entity_manager', new Definition(EntityManager::class, ['connection', 'configuration', 'events']));

        (new TimedEntityManagerPass())->process($container);

        foreach (['doctrine.orm.default_entity_manager', 'doctrine.orm.other_entity_manager'] as $id) {
            $definition = $container->getDefinition($id);
            self::assertSame(TimedEntityManager::class, $definition->getClass());
            self::assertCount(4, $definition->getArguments());
            self::assertEquals(new Reference(RequestTiming::class), $definition->getArgument(3));
        }
    }

    public function testAnAbstractDefinitionAndOtherServicesAreLeftAlone(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('doctrine.orm.entity_manager.abstract', (new Definition(EntityManager::class))->setAbstract(true));
        $container->setDefinition('some.service', new Definition(\stdClass::class));

        (new TimedEntityManagerPass())->process($container);

        self::assertSame(EntityManager::class, $container->getDefinition('doctrine.orm.entity_manager.abstract')->getClass());
        self::assertSame([], $container->getDefinition('doctrine.orm.entity_manager.abstract')->getArguments());
        self::assertSame(\stdClass::class, $container->getDefinition('some.service')->getClass());
    }
}
