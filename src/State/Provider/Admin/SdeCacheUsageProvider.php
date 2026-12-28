<?php

declare(strict_types=1);

namespace App\State\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\SdeCacheUsageResource;
use App\Industry\Infrastructure\Sde\ApcuAccess;
use App\Industry\Infrastructure\Sde\SdeCacheUsage;
use App\Security\AdminChecker;
use App\Service\Account\AuthenticatedUser;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProviderInterface<SdeCacheUsageResource>
 */
final readonly class SdeCacheUsageProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private AdminChecker $adminChecker,
        private ApcuAccess $apcu,
        private SdeCacheUsage $usage,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SdeCacheUsageResource
    {
        $user = $this->authenticatedUser->require();
        if (!$this->adminChecker->isAdmin($user)) {
            throw new AccessDeniedHttpException('Forbidden');
        }

        $resource = new SdeCacheUsageResource();
        $resource->apcuEnabled = $this->apcu->isEnabled();
        if (!$resource->apcuEnabled) {
            return $resource;
        }

        $resource->usedMemoryBytes = $this->apcu->usedMemoryBytes();
        $resource->totalMemoryBytes = $this->apcu->totalMemoryBytes();
        $resource->hits = $this->usage->hits();
        $resource->misses = $this->usage->misses();
        $resource->since = (new \DateTimeImmutable('@'.$this->apcu->startTime()))->format(\DateTimeInterface::ATOM);

        return $resource;
    }
}
