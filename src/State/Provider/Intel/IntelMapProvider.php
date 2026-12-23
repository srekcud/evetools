<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelMap;

/**
 * @implements ProviderInterface<IntelMap>
 */
final readonly class IntelMapProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelMap
    {
        return new IntelMap();
    }
}
