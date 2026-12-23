<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelBridge;

/**
 * @implements ProviderInterface<IntelBridge>
 */
final readonly class IntelBridgeProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelBridge
    {
        return new IntelBridge();
    }
}
