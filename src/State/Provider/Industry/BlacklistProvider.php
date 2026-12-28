<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\BlacklistResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\IndustryBlacklistService;

/**
 * @implements ProviderInterface<BlacklistResource>
 */
class BlacklistProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryBlacklistService $blacklistService,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): BlacklistResource
    {
        $user = $this->authenticatedUser->require();

        $resource = new BlacklistResource();
        $resource->categories = $this->blacklistService->getCategories($user);
        $resource->groupIds = array_values($user->getIndustryBlacklistGroupIds());
        $resource->items = $this->blacklistService->getBlacklistedItems($user);
        $resource->excludeInvention = $user->isIndustryExcludeInvention();

        return $resource;
    }
}
