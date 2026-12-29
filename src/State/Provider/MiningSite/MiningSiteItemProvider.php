<?php

declare(strict_types=1);

namespace App\State\Provider\MiningSite;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\MiningSite\MiningSiteResource;
use App\Repository\MiningSiteRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\MiningOperation\MiningOperationAccess;
use App\Service\MiningSite\MiningSiteCompressionReport;
use App\Service\MiningSite\MiningSiteLedgerEtaReader;
use App\Service\MiningSite\MiningSiteRequest;
use App\State\Mapper\MiningSite\MiningSiteResourceMapper;

/**
 * @implements ProviderInterface<MiningSiteResource>
 */
final readonly class MiningSiteItemProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private MiningOperationAccess $access,
        private MiningSiteRepository $siteRepository,
        private MiningSiteResourceMapper $mapper,
        private MiningSiteCompressionReport $compressionReport,
        private MiningSiteLedgerEtaReader $ledgerEtaReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MiningSiteResource
    {
        $user = $this->authenticatedUser->require();

        $site = MiningSiteRequest::siteOf($this->siteRepository, $this->access, $user, $uriVariables['id']);
        $resource = $this->mapper->siteToResource($site);
        $resource->compression = $this->compressionReport->of($site);
        $ledgerEta = $this->ledgerEtaReader->read($site);
        $resource->ledgerEta = $ledgerEta?->eta?->setTimezone(new \DateTimeZone('UTC'));
        $resource->ledgerEtaUnknownReason = $ledgerEta?->unknownReason?->value;

        return $resource;
    }
}
