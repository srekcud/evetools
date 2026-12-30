<?php

declare(strict_types=1);

namespace App\DependencyInjection;

use App\Doctrine\Timing\TimedEntityManager;
use App\Service\Timing\RequestTiming;
use Doctrine\ORM\EntityManager;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

final class TimedEntityManagerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        foreach ($container->getDefinitions() as $definition) {
            if ($definition->isAbstract() || $definition->getClass() !== EntityManager::class) {
                continue;
            }

            $definition->setClass(TimedEntityManager::class);
            $definition->addArgument(new Reference(RequestTiming::class));
        }
    }
}
