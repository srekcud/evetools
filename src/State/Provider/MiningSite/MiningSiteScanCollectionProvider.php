<?php

declare(strict_types=1);

namespace App\State\Provider\MiningSite;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\MiningSite\MiningSiteScanResource;
use App\Repository\MiningSiteRepository;
use App\Repository\MiningSiteScanRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\MiningOperation\MiningOperationAccess;
use App\Service\MiningSite\MiningSiteRequest;
use App\State\Mapper\MiningSite\MiningSiteResourceMapper;

/**
 * @implements ProviderInterface<MiningSiteScanResource>
 */
final readonly class MiningSiteScanCollectionProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private MiningOperationAccess $access,
        private MiningSiteRepository $siteRepository,
        private MiningSiteScanRepository $scanRepository,
        private MiningSiteResourceMapper $mapper,
    ) {
    }

    /**
     * @return list<MiningSiteScanResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $site = MiningSiteRequest::siteOf($this->siteRepository, $this->access, $user, $uriVariables['siteId']);

        return $this->mapper->scansToResources($this->scanRepository->findBySiteChronological($site));
    }
}
