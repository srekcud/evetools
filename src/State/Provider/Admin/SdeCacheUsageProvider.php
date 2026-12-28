<?php

declare(strict_types=1);

namespace App\State\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\SdeCacheUsageResource;
use App\Entity\User;
use App\Industry\Infrastructure\Sde\ApcuAccess;
use App\Industry\Infrastructure\Sde\SdeCacheUsage;
use App\Security\AdminChecker;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * @implements ProviderInterface<SdeCacheUsageResource>
 */
final readonly class SdeCacheUsageProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private AdminChecker $adminChecker,
        private ApcuAccess $apcu,
        private SdeCacheUsage $usage,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SdeCacheUsageResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new UnauthorizedHttpException('Bearer', 'Unauthorized');
        }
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
