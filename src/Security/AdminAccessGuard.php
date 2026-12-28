<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Service\Account\AuthenticatedUser;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class AdminAccessGuard
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly AdminChecker $adminChecker,
    ) {
    }

    public function requireAdmin(): User
    {
        $user = $this->authenticatedUser->require();

        if (!$this->adminChecker->isAdmin($user)) {
            throw new AccessDeniedHttpException('Forbidden');
        }

        return $user;
    }
}
