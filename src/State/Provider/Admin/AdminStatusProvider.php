<?php

declare(strict_types=1);

namespace App\State\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\AdminStatusResource;
use App\Security\AdminChecker;
use App\Service\Account\AuthenticatedUser;
use App\Service\Admin\AdminService;
use App\Service\Admin\AdminStatusEvaluator;
use App\Service\Admin\InFlightMessageRegistry;
use App\Service\Admin\MessengerQueueService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProviderInterface<AdminStatusResource>
 */
class AdminStatusProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly AdminService $adminService,
        private readonly MessengerQueueService $queueService,
        private readonly InFlightMessageRegistry $inFlightMessages,
        private readonly AdminStatusEvaluator $evaluator,
        private readonly AdminChecker $adminChecker,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminStatusResource
    {
        $user = $this->authenticatedUser->require();

        if (!$this->adminChecker->isAdmin($user)) {
            throw new AccessDeniedHttpException('Forbidden');
        }

        $stats = $this->adminService->getStats();

        $status = $this->evaluator->evaluate(
            $stats['schedulerHealth'],
            $stats['users']['invalid'],
            $this->queueService->getDepth('async'),
            $this->queueService->getDepth('failed'),
            $this->inFlightMessages->oldestRunningSeconds(),
        );

        $resource = new AdminStatusResource();
        $resource->level = $status->level;
        $resource->rules = $status->rules;

        return $resource;
    }
}
