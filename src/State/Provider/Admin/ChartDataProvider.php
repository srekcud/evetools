<?php

declare(strict_types=1);

namespace App\State\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\ChartResource;
use App\Entity\User;
use App\Security\AdminChecker;
use App\Service\Account\AuthenticatedUser;
use App\Service\Admin\AdminService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProviderInterface<ChartResource>
 */
class ChartDataProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly AdminService $adminService,
        private readonly AdminChecker $adminChecker,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ChartResource
    {
        $user = $this->authenticatedUser->require();

        $this->checkAdminAccess($user);

        $chartData = $this->adminService->getChartData();

        $resource = new ChartResource();
        $resource->registrations = $chartData['registrations'] ?? [];
        $resource->activity = $chartData['activity'] ?? [];

        return $resource;
    }

    private function checkAdminAccess(User $user): void
    {
        if (!$this->adminChecker->isAdmin($user)) {
            throw new AccessDeniedHttpException('Forbidden');
        }
    }
}
