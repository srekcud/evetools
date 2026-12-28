<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\StructureListExportResource;
use App\Repository\IndustryStructureConfigRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<StructureListExportResource>
 */
class StructureListExportProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryStructureConfigRepository $structureConfigRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StructureListExportResource
    {
        $user = $this->authenticatedUser->require();

        $resource = new StructureListExportResource();
        $resource->structures = array_values(array_map(
            static fn ($structure): array => [
                'name' => $structure->getName(),
                'locationId' => $structure->getLocationId(),
                'solarSystemId' => $structure->getSolarSystemId(),
                'structureType' => $structure->getStructureType(),
                'securityType' => $structure->getSecurityType(),
                'rigs' => array_values($structure->getRigs()),
                'facilityTaxRate' => $structure->getFacilityTaxPercent(),
            ],
            $this->structureConfigRepository->findByUser($user),
        ));

        return $resource;
    }
}
