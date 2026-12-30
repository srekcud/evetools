<?php

namespace App;

use App\DependencyInjection\TimedCachePoolPass;
use App\DependencyInjection\TimedEntityManagerPass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new TimedCachePoolPass(), PassConfig::TYPE_BEFORE_REMOVING, 10);
        $container->addCompilerPass(new TimedEntityManagerPass(), PassConfig::TYPE_BEFORE_REMOVING);
    }
}
